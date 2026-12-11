<?php

namespace App\Services;

use App\Exceptions\WorkspaceVersionConflict;
use App\Models\Animal;
use App\Models\Finca;
use App\Models\Potrero;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkspaceSync
{
    // Phase 5 registers a module here only after its domain adapter/serialization exists.
    private const MODULES = WorkspaceModules::MODELS;

    private function downloadModules(): array
    {
        // Old open tabs retain their v4 contract and can drain their existing queues.
        $modules=array_diff_key(self::MODULES,['actividades'=>true,'reproduccion'=>true]);$schema=(int)request()->header('X-Bovi-Workspace-Schema',4);
        foreach(['actividades'=>[5,'actividades'],'reproduccion'=>[6,'reproducciones']] as $module=>[$version,$table])if($schema>=$version&&\Illuminate\Support\Facades\Schema::hasTable($table))$modules[$module]=self::MODULES[$module];
        return $modules;
    }

    public function __construct(private readonly WorkspaceJournal $journal, private readonly WorkspaceRecords $records) {}

    public function apply(User $user, string $device, array $input, ?array $clientContext=null): array
    {
        // Advisory envelope metadata stays outside the domain operation/hash.
        // Old frozen wires and receipts remain byte-for-byte compatible.
        $context=$clientContext===null?null:Validator::make(['context'=>$clientContext],[
            'context'=>'required|array:version,origin,executed_at',
            'context.version'=>'required|integer|in:1','context.origin'=>'required|in:online,offline',
            'context.executed_at'=>['required','string','max:24','regex:/^[1-9][0-9]{3}-/','date_format:Y-m-d\\TH:i:s.v\\Z'],
        ])->validate()['context'];
        $declared=$context?\Carbon\CarbonImmutable::parse($context['executed_at'])->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'):null;
        $operation=isset($input['operation_uuid'])&&Str::isUuid($input['operation_uuid'])?strtolower($input['operation_uuid']):null;
        $source=$context?'sync_'.$context['origin'].'_declarado':(request()->is('api/offline/*')?'sincronizacion':'online');
        return app(AuditContext::class)->run($user,fn()=>$this->applyOperation($user,$device,$input),$operation,$source,declaredAt:$declared);
    }

    private function applyOperation(User $user, string $device, array $input): array
    {
        $op = Validator::make($input, [
            'operation_uuid' => 'required|uuid', 'record_uuid' => 'required|uuid',
            'module' => 'required|in:'.implode(',', array_keys(self::MODULES)), 'type' => 'required|in:create,update,delete',
            'base_version' => 'required_unless:type,create|prohibited_if:type,create|integer|min:1',
            'data' => 'present|array',
        ])->validate();
        $op['operation_uuid'] = strtolower($op['operation_uuid']);
        $op['record_uuid'] = strtolower($op['record_uuid']);
        $hash = hash('sha256', json_encode($this->canonical($op), JSON_THROW_ON_ERROR));

        return $this->journal->transaction($user->id, function () use ($user, $device, $op, $hash) {
            $receipt = DB::table('workspace_sync_receipts')->where('user_id', $user->id)->where('operation_uuid', $op['operation_uuid'])->first();
            if ($receipt) {
                if (! hash_equals($receipt->request_hash, $hash)) {
                    return ['status' => 409, 'error' => 'operation_uuid_reused'];
                }
                // Recheck ownership before replaying any previously authorized payload.
                $savedResult = json_decode($receipt->result, true, flags: JSON_THROW_ON_ERROR);
                if (! $this->receiptAuthorized($user, $op['module'], $savedResult)) {
                    return ['status' => 404, 'error' => 'record_unavailable'];
                }
                if (! isset($savedResult['record']) && ! isset($savedResult['current'])) {
                    return $savedResult;
                }
                if ($user->isVeterinarian()) return $savedResult;
                $class = self::MODULES[$op['module']];
                $record = $class::withTrashed()->where('user_id', $user->id)->where('client_uuid', $op['record_uuid'])->first();
                if (! $record || ($op['module'] !== 'perfil' && ! $record instanceof Finca && ! Finca::withTrashed()->where('user_id', $user->id)->whereKey($record->finca_id)->exists())
                    || (in_array($op['module'], ['produccion', 'salud'], true) && ! Animal::withTrashed()->where('user_id', $user->id)->whereKey($record->animal_id)->exists())
                    || (in_array($op['module'], ['ingresos','egresos'], true) && $record->animal_id && ! Animal::withTrashed()->where('user_id', $user->id)->whereKey($record->animal_id)->exists())) {
                    return ['status' => 404, 'error' => 'record_unavailable'];
                }

                return $savedResult;
            }
            try {
                // Use a savepoint so validation/domain failures never leave side effects.
                $result = DB::transaction(function () use ($user, $op) {
                    $class = self::MODULES[$op['module']];
                    $record = null;
                    $ownerId = $user->id;
                    if ($op['type'] === 'create') {
                        if(DB::table('farm_purged_records')->where('module',$op['module'])->where('record_uuid',$op['record_uuid'])->exists())return ['status'=>404,'error'=>'record_unavailable'];
                        if ($class::withTrashed()->where('client_uuid', $op['record_uuid'])->exists()) {
                            return ['status' => 409, 'error' => 'record_uuid_exists'];
                        }
                    } else {
                        $record = $this->records->find($user, $op['module'], $op['record_uuid'], uuid: true, trashed: true);
                        $ownerId = $record->user_id;
                        if ($record->trashed() || (int) $record->version !== (int) $op['base_version']) {
                            throw new WorkspaceVersionConflict($record);
                        }
                    }
                    $data = $op['data'];
                    unset($data['user_id'], $data['codigo'], $data['finca_id'], $data['version'], $data['client_uuid']);
                    if (! in_array($op['module'], ['fincas','perfil'], true) && $op['type'] !== 'delete') {
                        $ref = Validator::make($data, ['finca_uuid' => 'required|uuid'])->validate();
                        $finca = app(FarmAccess::class)->farms($user)->where('client_uuid', strtolower($ref['finca_uuid']))->lockForUpdate()->first();
                        if (! $finca) {
                            throw ValidationException::withMessages(['finca_uuid' => 'La finca no está disponible. Sincroniza o resuelve primero su operación.']);
                        }
                        $data['finca_id'] = $finca->id;
                        $ownerId = $finca->user_id;
                        if (in_array($op['module'], ['ingresos','egresos'], true)) {
                            Validator::make($data, ['animal_uuid' => 'nullable|uuid', 'salud_uuid' => 'nullable|uuid'])->validate();
                            $data['animal_id'] = empty($data['animal_uuid']) ? null : Animal::where('user_id', $ownerId)->where('client_uuid', strtolower($data['animal_uuid']))->lockForUpdate()->firstOrFail()->id;
                            if ($op['module'] === 'egresos') $data['salud_id'] = empty($data['salud_uuid']) ? null : \App\Models\Salud::where('user_id', $ownerId)->where('client_uuid', strtolower($data['salud_uuid']))->lockForUpdate()->firstOrFail()->id;
                        }
                        if (in_array($op['module'], ['produccion', 'salud'], true)) {
                            Validator::make($data, ['animal_uuid' => 'required|uuid'])->validate();
                            $data['animal_id'] = Animal::where('user_id', $ownerId)->where('client_uuid', strtolower($data['animal_uuid']))->lockForUpdate()->firstOrFail()->id;
                        }
                        if ($op['module'] === 'animales' && array_key_exists('potrero_uuid', $data)) {
                            Validator::make($data, ['potrero_uuid' => 'nullable|uuid'])->validate();
                            $data['potrero_id'] = $data['potrero_uuid'] ? Potrero::where('user_id', $ownerId)->where('finca_id', $finca->id)
                                ->where('client_uuid', strtolower($data['potrero_uuid']))->lockForUpdate()->firstOrFail()->id : null;
                        }
                    }
                    $animalId=in_array($op['module'],['ingresos','egresos'],true)?($data['animal_id']??$record?->animal_id):null;
                    $oldPotrero=$animalId?Animal::where('user_id',$ownerId)->whereKey($animalId)->value('potrero_id'):null;
                    $saved = $this->records->write($user, $op['module'], $op['type'], $data + (isset($op['base_version']) ? ['base_version' => $op['base_version']] : []), $record, $op['record_uuid']);
                    $related=[];
                    if($animalId){$a=Animal::where('user_id',$ownerId)->findOrFail($animalId);if($this->visibleRelated($user,$a))$related[]=['module'=>'animales','record'=>WorkspaceJournal::serialize($a)];
                        foreach(array_unique(array_filter([$oldPotrero,$a->potrero_id])) as $id){$p=Potrero::where('user_id',$ownerId)->find($id);if($p&&$this->visibleRelated($user,$p))$related[]=['module'=>'potreros','record'=>WorkspaceJournal::serialize($p)];}}
                    if($saved instanceof \App\Models\Egreso && $saved->salud_id){$s=\App\Models\Salud::where('user_id',$ownerId)->find($saved->salud_id);if($s&&$this->visibleRelated($user,$s))$related[]=['module'=>'salud','record'=>WorkspaceJournal::serialize($s)];}
                    if($saved instanceof \App\Models\Reproduccion)foreach($saved->crias??[] as $child){$a=Animal::where('user_id',$ownerId)->where('client_uuid',$child['record_uuid'])->firstOrFail();if($this->visibleRelated($user,$a))$related[]=['module'=>'animales','record'=>WorkspaceJournal::serialize($a)];if($a->potrero_id){$p=Potrero::where('user_id',$ownerId)->findOrFail($a->potrero_id);if($this->visibleRelated($user,$p))$related[]=['module'=>'potreros','record'=>WorkspaceJournal::serialize($p)];}}

                    return ['status' => $op['type'] === 'create' ? 201 : 200, 'record' => WorkspaceJournal::serialize($saved),'related'=>$related];
                });
            } catch (WorkspaceVersionConflict $error) {
                $result = ['status' => 409, 'error' => 'version_conflict', 'current' => WorkspaceJournal::serialize($error->current)];
            } catch (ValidationException $error) {
                $result = ['status' => 422, 'error' => 'validation_failed', 'errors' => $error->errors()];
            } catch (ModelNotFoundException|AuthorizationException $error) {
                $result = ['status' => 404, 'error' => 'record_unavailable'];
            }
            DB::table('workspace_sync_receipts')->insert([
                'user_id' => $user->id, 'device_uuid' => $device, 'operation_uuid' => $op['operation_uuid'],
                'request_hash' => $hash, 'result' => json_encode($result, JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);

            return $result;
        });
    }

    public function snapshot(User $user, bool $chunkTransport = false): array
    {
        return $this->readTransaction($user, function ($head, $access, $positions) use ($user, $chunkTransport) {
            $catalog = $this->catalog($user);
            if($user->isVeterinarian())$catalog['collaboration']=['access'=>$access,'positions'=>$positions];
            $id = (string) Str::uuid();
            $json = json_encode($catalog, JSON_THROW_ON_ERROR);
            $chunkStorage = \Illuminate\Support\Facades\Schema::hasTable('workspace_snapshot_chunks');
            abort_if(!$chunkStorage && strlen($json)>512*1024,503,'Falta aplicar la migración de bloques offline. La copia anterior se conserva.');
            $chunks = str_split($json, 128 * 1024);
            $metadata = ['chunk_storage'=>1,'parts'=>count($chunks),'bytes'=>strlen($json),'sha256'=>hash('sha256',$json),'chunk_transport'=>$chunkTransport];
            DB::table('workspace_sync_snapshots')->insert([
                'id' => $id, 'user_id' => $user->id, 'sequence' => $head,
                'payload' => $chunkStorage ? json_encode($metadata, JSON_THROW_ON_ERROR) : $json, 'expires_at' => now()->addDay(),
            ]);
            if($chunkStorage)foreach($chunks as $index=>$chunk)DB::table('workspace_snapshot_chunks')->insert(['snapshot_id'=>$id,'part'=>$index+1,'payload'=>base64_encode($chunk)]);

            return $this->page($user, $id, 1);
        });
    }

    public function page(User $user, string $id, int $page): array
    {
        return $this->journal->transaction($user->id, function () use ($user, $id, $page) {
            $snapshot = DB::table('workspace_sync_snapshots')->where('user_id', $user->id)->where('id', $id)->first();
            abort_unless($snapshot, 404);
            abort_if(now()->greaterThan($snapshot->expires_at), 410);
            $data = json_decode($snapshot->payload, true, flags: JSON_THROW_ON_ERROR);
            $metadata = isset($data['chunk_storage']) ? $data : null;
            if($metadata){
                $parts=DB::table('workspace_snapshot_chunks')->where('snapshot_id',$id)->orderBy('part')->get();
                abort_unless($parts->count()===$metadata['parts'],409,'La copia está incompleta.');
                $json='';foreach($parts as $index=>$part){abort_unless($part->part===$index+1 || (int)$part->part===$index+1,409);$decoded=base64_decode($part->payload,true);abort_if($decoded===false,409);$json.=$decoded;}
                abort_unless(strlen($json)===$metadata['bytes'] && hash_equals($metadata['sha256'],hash('sha256',$json)),409);
                $data=json_decode($json,true,flags:JSON_THROW_ON_ERROR);
            }
            if($user->isVeterinarian())abort_unless(isset($data['collaboration'])&&$data['collaboration']['access']===$this->accessManifest($user),409,'Tus asignaciones cambiaron. Conserva tus pendientes y actualiza los datos.');
            // Old materialized pages cannot retain records whose access was revoked.
            foreach (self::MODULES as $module => $class) {
                $ids = array_column(array_filter($data['records'], fn ($row) => $row['module'] === $module), 'record_uuid');
                if(!$ids)continue;
                $query = $this->authorizedQuery($module,$user)->whereIn('client_uuid', $ids);
                abort_unless($query->count() === count($ids), 409, 'Los permisos o las referencias cambiaron. Repite la descarga.');
            }
            $potreros = array_column($data['references']['potreros'], 'id');
            abort_unless($this->authorizedQuery('potreros',$user)->whereIn('id',$potreros)->count()===count($potreros),409);
            $pages = $metadata && $metadata['chunk_transport'] ? $metadata['parts'] : max(1, (int) ceil(count($data['records']) / 100));
            abort_if($page < 1 || $page > $pages, 404);
            $complete = $page === $pages;
            if($user->isVeterinarian())abort_unless($data['collaboration']['access']===$this->accessManifest($user),409,'Las asignaciones cambiaron durante la descarga.');
            $cursor=$complete?($user->isVeterinarian()?$this->collaborativeCursor($user,$data['collaboration']['positions'],$data['collaboration']['access']):$this->cursor($user,(int)$snapshot->sequence)):null;
            if($metadata && $metadata['chunk_transport'])return ['account_id'=>$user->id,'snapshot_uuid'=>$id,'format'=>'catalog-chunks-v1',
                'total_records'=>count($data['records']),'total_bytes'=>$metadata['bytes'],'sha256'=>$metadata['sha256'],'part'=>$page,'parts'=>$pages,
                'chunk'=>$parts[$page-1]->payload,'complete'=>$complete,'next_page'=>$complete?null:$page+1,'cursor'=>$cursor];

            return ['account_id' => $user->id, 'snapshot_uuid' => $id, 'total_records' => count($data['records']),
                'records' => array_slice($data['records'], ($page - 1) * 100, 100), 'references' => $data['references'],
                'complete' => $complete, 'next_page' => $complete ? null : $page + 1,
                'cursor' => $cursor]+($user->isVeterinarian()?['access'=>$data['collaboration']['access']]:[]);
        });
    }

    public function changes(User $user, string $cursor): array
    {
        try {
            $position = json_decode(Crypt::decryptString($cursor), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['cursor' => 'El cursor no es válido.']);
        }
        abort_unless(($position['owner'] ?? null) === $user->id && ($position['kind'] ?? null) === 'workspace', 404);
        if($user->isVeterinarian())return $this->collaborativeChanges($user,$position);
        abort_if(isset($position['positions']),409,'El tipo de cuenta cambió. Actualiza los datos.');

        return $this->journal->transaction($user->id, function ($head) use ($user, $position) {
            $modules=$this->downloadModules();$valid=[];$members=[];
            \App\Models\WorkspaceProfile::firstOrCreate(['user_id'=>$user->id],['name'=>$user->name]);
            // Always recheck authorization, even when the journal head did not
            // change. Membership needs IDs only, not full domain serialization.
            foreach($modules as $module=>$class){
                $members[$module]=$this->authorizedQuery($module,$user)->orderBy('id')->limit(10001)->pluck('id','client_uuid')->all();
                abort_if(count($members[$module])>10000,422,'La copia local admite hasta diez mil registros por módulo; la copia anterior se conserva.');
                $valid[$module]=array_keys($members[$module]);
            }
            $scan = DB::table('workspace_sync_changes')->where('user_id', $user->id)
                ->whereIn('module',array_keys($modules))
                ->where('sequence', '>', $position['sequence'])->where('sequence', '<=', $head)->orderBy('sequence')->limit(200)->get();
            $changes = [];
            $rows=collect();
            foreach($scan->groupBy('module') as $module=>$events){
                $ids=[];foreach($events as $event)if(isset($members[$module][$event->record_uuid]))$ids[]=$members[$module][$event->record_uuid];
                if($ids)$rows=$rows->concat($this->authorizedQuery($module,$user)->whereIn('id',array_unique($ids))->get());
            }
            $serialized=WorkspaceJournal::serializeMany($rows);$currentByKey=[];
            foreach($rows->values() as $i=>$row){$module=WorkspaceModules::name($row);$currentByKey[$module.':'.$row->client_uuid]=['module'=>$module]+$serialized[$i];}
            foreach ($scan as $event) {
                // Publish current authorized values, never a former owner's historical payload.
                $current = $currentByKey[$event->module.':'.$event->record_uuid]??null;
                $changes[] = $current ? ['module' => $event->module, 'action' => 'upsert', 'record' => $current]
                    : ['module' => $event->module, 'action' => 'remove', 'record_uuid' => $event->record_uuid];
            }
            $sequence = $scan->isEmpty() ? $head : (int) $scan->last()->sequence;

            $paddocks=$this->authorizedQuery('potreros',$user)->orderBy('id')->whereIn('id',array_values($members['potreros']))->get();
            $paddockData=array_map(fn($row)=>['module'=>'potreros']+$row,WorkspaceJournal::serializeMany($paddocks));
            return ['account_id' => $user->id, 'changes' => $changes, 'valid' => $valid, 'references' => $this->referenceCatalog($paddockData,$modules),
                'profile'=>['name'=>$user->name,'photo_url'=>$user->foto_url]+$user->accountStatus(),
                'cursor' => $this->cursor($user, $sequence), 'has_more' => $sequence < $head];
        });
    }

    private function catalog(User $user): array
    {
        \App\Models\WorkspaceProfile::firstOrCreate(['user_id'=>$user->id],['name'=>$user->name]);
        $records = [];
        $modules=$this->downloadModules();
        foreach ($modules as $module => $class) {
            $query=$this->authorizedQuery($module,$user);
            $rows = $query->orderBy('id')->limit(10001)->get();
            abort_if($rows->count() > 10000, 422, 'La copia local admite hasta diez mil registros por módulo; la copia anterior se conserva.');
            foreach (WorkspaceJournal::serializeMany($rows,$user) as $row) $records[] = ['module' => $module] + $row;
        }
        $potreros = array_values(array_filter($records, fn ($r) => $r['module'] === 'potreros'));
        return ['records' => $records, 'references' => $this->referenceCatalog($potreros,$modules)];
    }
    private function authorizedQuery(string $module,User $user)
    {
        if($user->isVeterinarian())return app(FarmAccess::class)->module($user,$module);
        $class=self::MODULES[$module];$query=in_array($module,['ingresos','egresos'],true)?FinancialService::authorized($class,$user->id):$class::where('user_id',$user->id);
        if(in_array($module,['actividades','reproduccion']))$query->withAuthorizedParents($user->id);
        if(!in_array($module,['fincas','perfil'],true))$query->whereHas('finca',fn($q)=>$q->delUsuario($user->id));
        if(in_array($module,['produccion','salud']))$query->whereHas('animal',fn($q)=>$q->where('user_id',$user->id));
        return $query;
    }
    private function referenceCatalog(array $potreros,array $modules):array
    {
        return ['potreros'=>$potreros,'tipos'=>Animal::getTipos(),'razas'=>Animal::getRazas(),
            'workspace_schema'=>isset($modules['reproduccion'])?6:(isset($modules['actividades'])?5:4),'complete_modules'=>array_keys($modules),'alert_rules'=>AlertRules::catalog(),
            'financial_types'=>\App\Models\Ingreso::getTipos(),'financial_categories'=>\App\Models\Egreso::getCategorias()];
    }

    private function cursor(User $user, int $sequence): string
    {
        return Crypt::encryptString(json_encode(['kind' => 'workspace', 'owner' => $user->id, 'sequence' => $sequence], JSON_THROW_ON_ERROR));
    }

    /** A versioned read contract; the owner scalar cursor remains unchanged. */
    private function accessManifest(User $actor): array
    {
        $farms=app(FarmAccess::class)->farms($actor)->orderBy('id')->get(['id','user_id','client_uuid']);
        return ['version'=>1,'revision'=>(int)User::whereKey($actor->id)->value('farm_access_revision'),
            'farms'=>$farms->pluck('client_uuid')->all(),
            'fingerprint'=>hash('sha256',json_encode($farms->map(fn($f)=>[$f->id,$f->user_id,$f->client_uuid])->all(),JSON_THROW_ON_ERROR))];
    }

    private function readTransaction(User $actor, callable $callback): mixed
    {
        return $this->journal->transaction($actor->id,function($head)use($actor,$callback){
            if(!$actor->isVeterinarian())return $callback($head,null,null);
            \App\Models\WorkspaceProfile::firstOrCreate(['user_id'=>$actor->id],['name'=>$actor->name]);
            $head=(int)DB::table('workspace_sync_heads')->where('user_id',$actor->id)->value('sequence');
            $access=$this->accessManifest($actor);
            $owners=app(FarmAccess::class)->farms($actor)->pluck('user_id')->push($actor->id)->unique()->sort()->values()->all();
            // Same actor-first lock order as apply(); canonical owners then have
            // a deterministic order. The existing transaction retries deadlocks.
            $lock=function($index,$positions)use(&$lock,$owners,$actor,$head,$access,$callback){
                if($index===count($owners)){
                    abort_unless($access===$this->accessManifest($actor),409,'Las asignaciones cambiaron. Repite la descarga.');
                    return $callback($head,$access,$positions);
                }
                $owner=(int)$owners[$index];
                if($owner===$actor->id)return $lock($index+1,$positions+[$owner=>$head]);
                return $this->journal->transaction($owner,fn($sequence)=>$lock($index+1,$positions+[$owner=>$sequence]));
            };
            return $lock(0,[]);
        });
    }

    private function collaborativeCursor(User $actor,array $positions,array $access): string
    {
        return Crypt::encryptString(json_encode(['kind'=>'workspace','owner'=>$actor->id,'contract'=>2,'positions'=>$positions,'access'=>$access,'modules'=>array_keys($this->downloadModules())],JSON_THROW_ON_ERROR));
    }

    private function collaborativeChanges(User $actor,array $position): array
    {
        return $this->readTransaction($actor,function($head,$access,$heads)use($actor,$position){
            $modules=$this->downloadModules();$members=[];$valid=[];
            foreach($modules as $module=>$class){
                $members[$module]=$this->authorizedQuery($module,$actor)->orderBy('id')->limit(10001)->pluck('id','client_uuid')->all();
                abort_if(count($members[$module])>10000,422,'La copia anterior se conserva: demasiados registros para este contrato.');
                $valid[$module]=array_keys($members[$module]);
            }
            $base=['account_id'=>$actor->id,'access'=>$access,'valid'=>$valid];
            abort_unless($access===$this->accessManifest($actor),409,'Las asignaciones cambiaron durante la consulta.');
            // A changed grant also needs existing rows, not only new journal
            // events. Send the authoritative allowlist before requesting reset.
            if(($position['contract']??null)!==2||($position['access']??null)!==$access||($position['modules']??[])!==array_keys($modules)||array_keys($position['positions']??[])!==array_keys($heads))
                return $base+['changes'=>[],'reset_required'=>true,'has_more'=>false,'cursor'=>null];
            $positions=$position['positions'];$scan=collect();$budget=200;
            foreach($heads as $owner=>$sequence){
                abort_unless(is_int($positions[$owner])&&$positions[$owner]>=0&&$positions[$owner]<=$sequence,409);
                if(!$budget)continue;
                $events=DB::table('workspace_sync_changes')->where('user_id',$owner)->whereIn('module',array_keys($modules))
                    ->where('sequence','>',$positions[$owner])->where('sequence','<=',$sequence)->orderBy('sequence')->limit($budget)->get();
                $positions[$owner]=$events->isEmpty()?$sequence:(int)$events->last()->sequence;
                $scan=$scan->concat($events);$budget-=$events->count();
            }
            $rows=collect();
            foreach($scan->groupBy('module') as $module=>$events){
                $ids=[];foreach($events as $event)if(isset($members[$module][$event->record_uuid]))$ids[]=$members[$module][$event->record_uuid];
                if($ids)$rows=$rows->concat($this->authorizedQuery($module,$actor)->whereIn('id',array_unique($ids))->get());
            }
            $changes=[];
            foreach(WorkspaceJournal::serializeMany($rows,$actor) as $i=>$row)$changes[]=['module'=>WorkspaceModules::name($rows[$i]),'action'=>'upsert','record'=>['module'=>WorkspaceModules::name($rows[$i])]+$row];
            // Private/deleted UUIDs are never disclosed by scanning another
            // owner's diary. The complete allowlist removes remote deletions.
            $paddocks=$this->authorizedQuery('potreros',$actor)->orderBy('id')->get();
            $paddockData=array_map(fn($row)=>['module'=>'potreros']+$row,WorkspaceJournal::serializeMany($paddocks,$actor));
            abort_unless($access===$this->accessManifest($actor),409,'Las asignaciones cambiaron. Conserva los pendientes.');
            return $base+['changes'=>$changes,'references'=>$this->referenceCatalog($paddockData,$modules),
                'profile'=>['name'=>$actor->name,'photo_url'=>$actor->foto_url]+$actor->accountStatus(),
                'cursor'=>$this->collaborativeCursor($actor,$positions,$access),'has_more'=>$positions!==$heads];
        });
    }

    private function canonical(array $value): array
    {
        ksort($value);
        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = $this->canonical($item);
            }
        }

        return $value;
    }

    private function receiptAuthorized(User $user, string $module, array $result): bool
    {
        if ($user->isVeterinarian()) return $this->collaborativeReceiptAuthorized($user, $module, $result);
        $values = $result['related'] ?? [];
        foreach (['record', 'current'] as $field) {
            if (isset($result[$field])) $values[] = ['module' => $module, 'record' => $result[$field]];
        }
        $references = ['finca_uuid' => Finca::class, 'animal_uuid' => Animal::class,
            'potrero_uuid' => Potrero::class, 'salud_uuid' => \App\Models\Salud::class,
            'ingreso_venta_uuid' => \App\Models\Ingreso::class,'madre_uuid'=>Animal::class,'padre_uuid'=>Animal::class];
        foreach ($values as $value) {
            $class = self::MODULES[$value['module'] ?? ''] ?? null;
            if (! $class) return false;
            $record = $class::withTrashed()->where('user_id', $user->id)
                ->where('client_uuid', $value['record']['record_uuid'] ?? '')->first();
            if (! $record) return false;
            // Validate current references as well as the frozen response. A
            // receipt is not a permission grant for historical related data.
            foreach (['finca_id' => Finca::class, 'animal_id' => Animal::class,
                'potrero_id' => Potrero::class, 'salud_id' => \App\Models\Salud::class,
                'ingreso_venta_id' => \App\Models\Ingreso::class,'madre_id'=>Animal::class,'padre_id'=>Animal::class] as $field => $parent) {
                if ($record->$field && ! $parent::withTrashed()->where('user_id', $user->id)->whereKey($record->$field)->exists()) return false;
            }
            foreach ($references as $field => $parent) {
                if (! empty($value['record'][$field]) && ! $parent::withTrashed()->where('user_id', $user->id)->where('client_uuid', $value['record'][$field])->exists()) return false;
            }
            foreach($value['record']['crias']??[] as $child)if(!Animal::where('user_id',$user->id)->whereHas('finca',fn($q)=>$q->delUsuario($user->id))->where('client_uuid',$child['record_uuid'])->exists())return false;
        }
        return true;
    }

    private function visibleRelated(User $actor, \Illuminate\Database\Eloquent\Model $record): bool
    {
        return $actor->isOwner() || app(FarmAccess::class)->records($record->newQuery(),$actor)->whereKey($record->id)->exists();
    }

    private function collaborativeReceiptAuthorized(User $actor, string $module, array $result): bool
    {
        $values=$result['related']??[];
        foreach(['record','current'] as $field)if(isset($result[$field]))$values[]=['module'=>$module,'record'=>$result[$field]];
        foreach($values as $value){
            try{$record=$this->records->find($actor,$value['module'],$value['record']['record_uuid']??'',uuid:true,trashed:true);}
            catch(ModelNotFoundException|AuthorizationException){return false;}
            if($record instanceof Finca)return false; // No configuration writes by veterinarians.
            if(!empty($value['record']['finca_uuid'])&&!app(FarmAccess::class)->farms($actor)->where('client_uuid',$value['record']['finca_uuid'])->exists())return false;
            foreach(['animal'=>Animal::class,'potrero'=>Potrero::class,'salud'=>\App\Models\Salud::class,'madre'=>Animal::class,'padre'=>Animal::class,'ingreso_venta'=>\App\Models\Ingreso::class] as $name=>$class){
                $reference=$value['record'][$name.'_uuid']??null;if(!$reference)continue;
                $parent=$class::withTrashed()->where('user_id',$record->user_id)->where('client_uuid',$reference)->first();
                if(!$parent)return false;
                if($this->visibleRelated($actor,$parent))continue;
                // A main historical row may keep its original UUID reference;
                // this exception never authorizes replay of a full related row.
                if(!in_array($value['module'],['produccion','salud','ingresos','egresos','actividades','reproduccion'],true)||(int)$record->getAttribute($name.'_id')!==(int)$parent->id)return false;
            }
        }
        return true;
    }
}
