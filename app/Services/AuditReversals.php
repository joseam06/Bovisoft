<?php
namespace App\Services;
use App\Models\{FarmAuditEvent,User};
class AuditReversals {
    public function preview(User $owner,int $id):array {
        abort_unless($owner->isOwner(),404);
        $event=FarmAuditEvent::where('owner_id',$owner->id)->findOrFail($id);
        abort_unless(in_array($event->action,['update','revert','photo'],true)&&in_array($event->module,['fincas','animales','potreros','produccion','salud','actividades','reproduccion','perfil'],true),422,'Esta operación requiere su acción específica; no admite una reversión automática.');
        abort_unless(array_diff($event->changed_fields,['animales_actuales','codigo','deleted_at']),422,'Este indicador deriva de otras operaciones y no se revierte de forma independiente.');
        $record=app(WorkspaceRecords::class)->find($owner,$event->module,$event->record_uuid,true);
        abort_unless((int)$record->version===(int)$event->record_version,409,'Existen cambios posteriores. No se sobrescribirán; revisa el registro actual.');
        $restore=array_diff_key($event->before_values??[],array_flip(['codigo','deleted_at','animales_actuales']));
        if($event->module==='perfil')$restore=array_intersect_key($restore,array_flip($event->changed_fields));
        return compact('event','record','restore');
    }
    public function revert(User $owner,int $id,int $version):void {
        app(WorkspaceJournal::class)->transaction($owner->id,function()use($owner,$id,$version){
            ['event'=>$event,'record'=>$record,'restore'=>$restore]=$this->preview($owner,$id);
            abort_unless($version===$event->record_version,409,'La previsualización cambió. Vuelve a revisarla.');
            $input=array_replace($record->attributesToArray(),$restore,['base_version'=>$version]);
            if($event->module==='perfil')$input=$restore+['base_version'=>$version];
            app(AuditContext::class)->run($owner,fn()=>app(WorkspaceRecords::class)->write($owner,$event->module,'update',$input,$record),reverts:$event->id);
        });
    }
}
