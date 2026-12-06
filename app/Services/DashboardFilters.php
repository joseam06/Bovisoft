<?php
namespace App\Services;
use App\Models\Finca;
use Carbon\CarbonImmutable as Day;
use Illuminate\Http\Request;
final class DashboardFilters {
    public static function from(Request $request):array{
        $input=$request->validate(['periodo'=>'nullable|in:dia,semana,mes,anio,custom','desde'=>'nullable|date_format:Y-m-d','hasta'=>'nullable|date_format:Y-m-d|after_or_equal:desde|before_or_equal:today','finca_id'=>'nullable|string|max:36']);
        $today=Day::today();$period=$input['periodo']??'mes';$to=$today;$from=match($period){'dia'=>$today,'semana'=>$today->startOfWeek(),'anio'=>$today->startOfYear(),default=>$today->startOfMonth()};
        if($period==='custom'){$extra=$request->validate(['desde'=>'required|date_format:Y-m-d','hasta'=>'required|date_format:Y-m-d|after_or_equal:desde|before_or_equal:today']);$from=Day::parse($extra['desde']);$to=Day::parse($extra['hasta']);}
        abort_if($from->diffInDays($to)>366,422,'Selecciona un periodo de hasta un año por consulta.');$farm=null;
        if(!empty($input['finca_id'])){abort_unless(ctype_digit($input['finca_id'])?filter_var($input['finca_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])!==false:\Illuminate\Support\Str::isUuid($input['finca_id']),404);$farm=Finca::delUsuario($request->user()->id)->where(ctype_digit($input['finca_id'])?'id':'client_uuid',$input['finca_id'])->firstOrFail();}
        $days=(int)$from->diffInDays($to)+1;
        return ['periodo'=>$period,'desde'=>$from->toDateString(),'hasta'=>$to->toDateString(),'prev_desde'=>$from->subDays($days)->toDateString(),'prev_hasta'=>$from->subDay()->toDateString(),'finca_id'=>$farm?->id,'finca_uuid'=>$farm?->client_uuid,'today'=>$today->toDateString()];
    }
}
