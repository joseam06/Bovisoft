<?php

namespace App\Http\Controllers;

use App\Models\Salud;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class AlertaController extends Controller
{
    /**
     * Genera alertas dinámicamente desde registros de salud.
     * Retorna colección de arrays con estructura uniforme.
     */
    public static function generarAlertas(int $userId, ?int $limite = null): \Illuminate\Support\Collection
    {
        $actor=\App\Models\User::findOrFail($userId);
        $health=app(\App\Services\FarmAccess::class)->module($actor,'salud')->with(['animal:id,nombre,codigo', 'finca:id,nombre'])
            ->get(['id', 'client_uuid', 'animal_id', 'finca_id', 'tipo', 'categoria', 'estado', 'fecha_aplicacion', 'proxima_aplicacion', 'fin_carencia']);
        app(\App\Services\FarmReadProjection::class)->animals($health,$actor);
        $records=$health->map(fn ($r) => ['id' => $r->id, 'record_uuid' => $r->client_uuid, 'tipo' => $r->tipo, 'categoria' => $r->categoria, 'estado' => $r->estado,
                'fecha_aplicacion' => $r->getRawOriginal('fecha_aplicacion'), 'proxima_aplicacion' => $r->getRawOriginal('proxima_aplicacion'), 'fin_carencia' => $r->getRawOriginal('fin_carencia'),
                'animal_nombre' => $r->animal->nombre ?? $r->animal->codigo, 'finca_nombre' => $r->finca->nombre])->all();
        $paddocks = app(\App\Services\FarmAccess::class)->module($actor,'potreros')->with('finca:id,nombre')
            ->get(['id', 'client_uuid', 'finca_id', 'nombre', 'dias_descanso', 'fecha_ultima_rotacion'])->map(fn ($p) => [
                'id' => $p->id, 'record_uuid' => $p->client_uuid, 'nombre' => $p->nombre, 'dias_descanso' => $p->dias_descanso,
                'fecha_ultima_rotacion' => $p->getRawOriginal('fecha_ultima_rotacion'), 'finca_nombre' => $p->finca->nombre])->all();
        $alerts = collect(\App\Services\AlertRules::generate($records, Carbon::today()->format('Y-m-d'), $paddocks));
        $alerts=$alerts->merge(app(\App\Services\PlanningAlerts::class)->forUser($actor));
        if($actor->isOwner()&&($pending=app(\App\Services\FarmTrash::class)->unreviewed($actor)))$alerts->push([
            'id'=>'papelera-pendiente','tipo'=>'papelera','nivel'=>'info','titulo'=>'Registros eliminados pendientes de revisión',
            'descripcion'=>$pending.' registro(s) permanecen conservados en tu papelera.','animal'=>null,'finca'=>'Papelera del propietario',
            'fecha'=>today()->format('d/m/Y'),'salud_id'=>null,'url'=>route('trash.index'),'categoria'=>null,'icono'=>'fa-trash-can','color'=>'red']);
        if($actor->isVeterinarian()&&$actor->hasVerifiedEmail()){
            $invites=app(\App\Services\FarmInvitations::class)->inbox($actor)->latest()->get(['id','expires_at']);
            foreach($invites as $invite)$alerts->push(['id'=>'invitacion-'.$invite->id,'tipo'=>'invitacion','nivel'=>'info',
                'titulo'=>'Invitación para colaborar en fincas','descripcion'=>'Revisa la invitación y decide si deseas aceptar el acceso.',
                'animal'=>null,'finca'=>'Invitación pendiente','fecha'=>$invite->expires_at->format('d/m/Y'),'salud_id'=>null,
                'url'=>route('invitations.index'),'categoria'=>null,'icono'=>'fa-envelope','color'=>'red']);
        }
        $rank=['critico'=>0,'urgente'=>1,'advertencia'=>2,'info'=>3];$alerts=$alerts->sort(fn($a,$b)=>($rank[$a['nivel']]<=>$rank[$b['nivel']])?:strcmp($a['id'],$b['id']))->values();

        return $limite ? $alerts->take($limite) : $alerts;
    }

    /**
     * Cuenta total de alertas críticas + urgentes (para el badge de campanita).
     */
    public static function contarAlertasUrgentes(int $userId): int
    {
        return self::generarAlertas($userId)
            ->whereIn('nivel', ['critico', 'urgente'])
            ->count();
    }

    /**
     * Vista principal del módulo Alertas.
     */
    public function index()
    {
        $userId = Auth::id();
        $alertas = self::generarAlertas($userId);

        $criticas = $alertas->where('nivel', 'critico')->values();
        $urgentes = $alertas->where('nivel', 'urgente')->values();
        $advertencias = $alertas->where('nivel', 'advertencia')->values();
        $informativas = $alertas->whereIn('nivel', ['info'])->values();

        $alertCounts=['critico'=>$criticas->count(),'urgente'=>$urgentes->count(),'advertencia'=>$advertencias->count(),'info'=>$informativas->count()];
        $paginate=function($rows,$level){$total=$rows->count();$page=min(max(1,(int)request($level.'_page',1)),max(1,(int)ceil($total/40)));return (new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($page,40)->values(),$total,40,$page,['path'=>request()->url(),'pageName'=>$level.'_page']))->withQueryString();};
        $criticas=$paginate($criticas,'critico');$urgentes=$paginate($urgentes,'urgente');$advertencias=$paginate($advertencias,'advertencia');$informativas=$paginate($informativas,'info');

        return view('alertas.index', compact(
            'alertas', 'criticas', 'urgentes', 'advertencias', 'informativas', 'alertCounts'
        ));
    }

    /**
     * API JSON para la campanita (dropdown en header).
     */
    public function apiRecientes()
    {
        $alertas = self::generarAlertas(Auth::id(), 8);

        return response()->json($alertas);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private static function nombreTipo(string $tipo): string
    {
        return Salud::getTipos()[$tipo] ?? ucfirst($tipo);
    }
}
