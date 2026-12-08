<?php

namespace App\Http\Controllers;

use App\Models\WorkspaceProfile;
use App\Services\{DashboardFilters,DashboardInsights,DashboardPreferences,WorkspaceRecords};
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $filters=DashboardFilters::from($request);$result=app(DashboardInsights::class)->forUser($request->user(),$filters);
        $profile=WorkspaceProfile::firstOrCreate(['user_id'=>$request->user()->id],['name'=>$request->user()->name]);
        $summary=$result['summary']+['availability'=>array_fill_keys($result['complete_modules'],true)];
        // The dashboard displays four previews per group; Calendar retains
        // the complete agenda. Keep exact totals without embedding every event.
        foreach($summary['agenda'] as $group=>$events){$summary['agenda_counts'][$group]=count($events);$summary['agenda'][$group]=array_slice($events,0,4);}
        return view('dashboard',['summary'=>$summary,'fincas'=>$result['fincas'],'dashboardPreferences'=>$profile->dashboard_preferences??DashboardPreferences::defaults(),'dashboardProfile'=>$profile,'widgetLabels'=>DashboardPreferences::WIDGETS]);
    }
    public function preferences(Request $request){
        $profile=WorkspaceProfile::where('user_id',$request->user()->id)->firstOrFail();$value=DashboardPreferences::validate($request->input('dashboard_preferences',[]));
        try{app(WorkspaceRecords::class)->write($request->user(),'perfil','update',['base_version'=>$request->input('base_version'),'dashboard_preferences'=>$value],$profile);}catch(\App\Exceptions\WorkspaceVersionConflict){return back()->withErrors(['base_version'=>'Tu tablero cambió en otra pestaña. Revisa la selección actual antes de guardar.'])->withInput();}
        return redirect()->route('dashboard')->with('success','Preferencias del tablero guardadas.');
    }
}
