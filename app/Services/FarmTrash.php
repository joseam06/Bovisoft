<?php
namespace App\Services;
use App\Models\{User,Finca,Animal,Ingreso,Egreso,Salud};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class FarmTrash {
    public function query(User $owner,string $module){
        abort_unless($owner->isOwner()&&$module!=='perfil'&&isset(WorkspaceModules::MODELS[$module]),404);
        $class=WorkspaceModules::MODELS[$module];$q=$class::onlyTrashed()->where('user_id',$owner->id);
        if($module!=='fincas')$q->whereHas('finca',fn($f)=>$f->withTrashed()->where('user_id',$owner->id));
        return $q;
    }
    public function find(User $owner,string $module,string $uuid):Model {return $this->query($owner,$module)->where('client_uuid',$uuid)->lockForUpdate()->firstOrFail();}
    public function dependencies(Model $record,string $module):array {
        $out=[];$refs=match($module){
            'fincas'=>['animales'=>['finca_id'],'potreros'=>['finca_id'],'salud'=>['finca_id'],'producciones'=>['finca_id'],'ingresos'=>['finca_id'],'egresos'=>['finca_id'],'actividades'=>['finca_id'],'reproducciones'=>['finca_id'],'farm_memberships'=>['finca_id']],
            'animales'=>['animales'=>['madre_id','padre_id'],'salud'=>['animal_id'],'producciones'=>['animal_id'],'ingresos'=>['animal_id','active_sale_animal_id'],'egresos'=>['animal_id'],'actividades'=>['animal_id'],'reproducciones'=>['animal_id','padre_id']],
            'potreros'=>['animales'=>['potrero_id'],'actividades'=>['potrero_id']],
            'salud'=>['egresos'=>['salud_id']], 'ingresos'=>['animales'=>['ingreso_venta_id']],default=>[]};
        foreach($refs as $table=>$fields){$count=DB::table($table)->where(function($q)use($fields,$record){foreach($fields as $field)$q->orWhere($field,$record->id);})->count();if($count)$out[$table]=$count;}
        if($module==='animales'){
            $count=DB::table('reproducciones')->whereJsonContains('crias',[['record_uuid'=>$record->client_uuid]])->count();if($count)$out['crias_vinculadas']=$count;
        }
        if($module==='fincas'){
            $count=DB::table('farm_invitations')->where('status','pending')->whereJsonContains('farm_ids',$record->id)->count();if($count)$out['invitaciones']=$count;
        }
        return $out;
    }
    public function restore(User $owner,string $module,string $uuid,int $version,?int $animalVersion=null):Model {
        return app(WorkspaceJournal::class)->transaction($owner->id,function()use($owner,$module,$uuid,$version,$animalVersion){
            $record=$this->find($owner,$module,$uuid);abort_unless((int)$record->version===$version,409,'El registro cambió. Revisa nuevamente la papelera.');
            if($module!=='fincas')Finca::where('user_id',$owner->id)->lockForUpdate()->findOrFail($record->finca_id);
            foreach(['animal_id'=>Animal::class,'madre_id'=>Animal::class,'padre_id'=>Animal::class,'potrero_id'=>\App\Models\Potrero::class,'salud_id'=>Salud::class] as $field=>$class)
                if($record->$field)$class::where('user_id',$owner->id)->lockForUpdate()->findOrFail($record->$field);
            $before=app(AuditTrail::class)->values($record);$class=$record::class;
            // Make the locked row visible only inside this transaction so the
            // existing services can validate restoration. No observer bypass is
            // committed: the service saves/version/audit it, or all rolls back.
            DB::table($record->getTable())->where('id',$record->id)->update(['deleted_at'=>null]);
            $live=$class::where('user_id',$owner->id)->findOrFail($record->id);
            return app(AuditContext::class)->run($owner,function()use($owner,$module,$live,$version,$animalVersion){
                $input=array_replace($live->attributesToArray(),app(AuditTrail::class)->values($live));$input['base_version']=$version;
                if($module==='reproduccion')unset($input['crias']);
                if(in_array($module,['ingresos','egresos'],true)){
                    if($animalVersion!==null)$input['animal_base_version']=$animalVersion;
                    return app(FinancialService::class)->write($owner,$module,'restore',$input,$live,null);
                }
                return app(WorkspaceRecords::class)->write($owner,$module,'update',$input,$live);
            },restoring:['uuid'=>$uuid,'before'=>$before]);
        });
    }
    public function review(User $owner,string $module,string $uuid,int $version):void {
        app(WorkspaceJournal::class)->transaction($owner->id,function()use($owner,$module,$uuid,$version){
            $record=$this->find($owner,$module,$uuid);abort_unless((int)$record->version===$version,409);
            $key=['owner_id'=>$owner->id,'module'=>$module,'record_uuid'=>$uuid];$previous=DB::table('farm_trash_reviews')->where($key)->first();
            if($previous&&(int)$previous->version===$version)return;
            DB::table('farm_trash_reviews')->upsert([$key+['version'=>$version,'reviewed_at'=>now()]],array_keys($key),['version','reviewed_at']);
            app(AuditTrail::class)->administrative($owner,$owner,$module==='fincas'?$record->id:$record->finca_id,$module,'review',$uuid,$version,null,['reviewed'=>true]);
        });
    }
    public function purge(User $owner,string $module,string $uuid,int $version,string $confirmation):void {
        app(WorkspaceJournal::class)->transaction($owner->id,function()use($owner,$module,$uuid,$version,$confirmation){
            $record=$this->find($owner,$module,$uuid);abort_unless((int)$record->version===$version,409,'La versión cambió. No se eliminó ningún registro.');
            abort_unless(hash_equals((string)($record->codigo?:$uuid),$confirmation),422,'Escribe exactamente el código del registro.');
            if($this->dependencies($record,$module))throw ValidationException::withMessages(['dependencias'=>'Existen referencias activas o recuperables. No se eliminarán en cascada; revisa primero los registros relacionados.']);
            if($record instanceof Animal)app(AnimalPhotos::class)->schedulePurge($owner,$record);
            DB::table('farm_purged_records')->insert(['owner_id'=>$owner->id,'module'=>$module,'record_uuid'=>$uuid,'code_hash'=>hash('sha256',(string)($record->codigo?:$uuid)),'version'=>$version+1,'purged_at'=>now()]);
            $record->version=$version+1;
            if($module==='produccion')app(ProductionJournal::class)->transaction($owner->id,fn()=>app(ProductionJournal::class)->record($record,'remove'));
            else app(WorkspaceJournal::class)->record($record);
            $minimal=json_encode(['record_uuid'=>$uuid,'deleted'=>true,'purged'=>true,'version'=>$version+1],JSON_THROW_ON_ERROR);
            DB::table('workspace_sync_changes')->where('module',$module)->where('record_uuid',$uuid)->update(['payload'=>$minimal]);
            if($module==='produccion')DB::table('production_sync_changes')->where('record_uuid',$uuid)->update(['action'=>'remove','payload'=>json_encode(['record_uuid'=>$uuid,'finca_id'=>$record->finca_id,'version'=>$version+1,'deleted'=>true],JSON_THROW_ON_ERROR)]);
            // Retain request hashes/receipt identity: a lost response must never
            // recreate a record after its explicit permanent deletion.
            $cast=DB::getDriverName()==='mysql'?'CHAR':'TEXT';
            DB::table('workspace_sync_receipts')->whereRaw('CAST(result AS '.$cast.') LIKE ?',['%'.$uuid.'%'])->orderBy('id')->chunkById(100,function($rows)use($uuid){foreach($rows as $row){
                $result=json_decode($row->result,true,flags:JSON_THROW_ON_ERROR);
                if($this->containsRecord($result,$uuid))DB::table('workspace_sync_receipts')->where('id',$row->id)->update(['result'=>json_encode(['status'=>404,'error'=>'record_unavailable'])]);
            }});
            if($module==='produccion')DB::table('production_sync_receipts')->where('record_uuid',$uuid)->update(['result'=>json_encode(['status'=>404,'body'=>['error'=>'record_unavailable']])]);
            $accounts=DB::table('farm_memberships')->whereIn('finca_id',Finca::withTrashed()->where('user_id',$owner->id)->select('id'))->pluck('user_id')->push($owner->id)->unique()->all();
            DB::table('workspace_sync_snapshots')->whereIn('user_id',$accounts)->delete();
            DB::table('production_sync_snapshots')->where('user_id',$owner->id)->delete();
            // Privacy minimization is limited to the explicitly purged entity;
            // ordinary owners still have no audit editing/deletion API.
            DB::table('farm_audit_events')->where('owner_id',$owner->id)->where('module',$module)->where('record_uuid',$uuid)->update(['before_values'=>null,'after_values'=>null,'changed_fields'=>'[]']);
            app(AuditTrail::class)->administrative($owner,$owner,$module==='fincas'?$record->id:$record->finca_id,$module,'purge',$uuid,$version+1,['deleted'=>true],['purged'=>true]);
            DB::table('farm_trash_reviews')->where('owner_id',$owner->id)->where('module',$module)->where('record_uuid',$uuid)->delete();
            DB::table($record->getTable())->where('id',$record->id)->delete();
        });
    }
    private function containsRecord(array $value,string $uuid):bool {
        if(($value['record_uuid']??null)===$uuid)return true;
        foreach($value as $item)if(is_array($item)&&$this->containsRecord($item,$uuid))return true;
        return false;
    }
    public function unreviewed(User $owner):int {
        return DB::table('farm_audit_events as deleted')->where('deleted.owner_id',$owner->id)->where('deleted.action','delete')
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('farm_audit_events as newer')->whereColumn('newer.owner_id','deleted.owner_id')->whereColumn('newer.module','deleted.module')->whereColumn('newer.record_uuid','deleted.record_uuid')->whereIn('newer.action',['restore','purge'])->whereColumn('newer.record_version','>','deleted.record_version'))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('farm_trash_reviews as reviewed')->whereColumn('reviewed.owner_id','deleted.owner_id')->whereColumn('reviewed.module','deleted.module')->whereColumn('reviewed.record_uuid','deleted.record_uuid')->whereColumn('reviewed.version','>=','deleted.record_version')
                ->whereNotExists(fn($later)=>$later->selectRaw('1')->from('farm_audit_events as changed')->whereColumn('changed.owner_id','deleted.owner_id')->whereColumn('changed.module','deleted.module')->whereColumn('changed.record_uuid','deleted.record_uuid')->whereColumn('changed.record_version','>','reviewed.version')))->count();
    }
}
