<?php
$app=require __DIR__.'/stability-bootstrap.php';
$calendar=file_get_contents(app_path('Services/CalendarEvents.php'));
$calendar=str_replace('final class CalendarEvents','final class ProfiledCalendarEvents',$calendar);
$calendar=str_replace('public static function dates','public static array $timings=[]; public static function dates',$calendar);
foreach(['$zoneToday=[];'=>"\$clock=hrtime(true);\$zoneToday=[];",'if(\\Illuminate\\Support\\Facades\\Schema::hasTable'=>"self::\$timings['activities_ms']=(hrtime(true)-\$clock)/1e6;\$clock=hrtime(true);if(\\Illuminate\\Support\\Facades\\Schema::hasTable","if(empty(\$filters['_origins_only'])){"=>"self::\$timings['reproduction_ms']=(hrtime(true)-\$clock)/1e6;\$clock=hrtime(true);if(empty(\$filters['_origins_only'])){","if(empty(\$filters['_planning_only'])){"=>"self::\$timings['health_paddocks_ms']=(hrtime(true)-\$clock)/1e6;\$clock=hrtime(true);if(empty(\$filters['_planning_only'])){"] as $from=>$to){if(!str_contains($calendar,$from))throw new RuntimeException('Punto de calendario ausente');$calendar=str_replace($from,$to,$calendar);}
$file=sys_get_temp_dir().'/bovisoft-stability-profiled-calendar.php';file_put_contents($file,$calendar);require $file;
$app->instance(App\Services\CalendarEvents::class,new App\Services\ProfiledCalendarEvents);
$text=file_get_contents(app_path('Services/DashboardInsights.php'));
$text=str_replace('final class DashboardInsights {','final class ProfiledDashboardInsights { public static array $timings=[];',$text);
foreach(['$raw=[];'=>"\$start=hrtime(true);\$raw=[];",'$refs=[];'=>"self::\$timings['fetch_ms']=(hrtime(true)-\$start)/1e6;\$start=hrtime(true);\$refs=[];",'$events=Schema::'=>"self::\$timings['projection_ms']=(hrtime(true)-\$start)/1e6;\$start=hrtime(true);\$events=Schema::","return ['summary'=>\$this->summarize(\$model,\$filters,\$events),"=>"self::\$timings['calendar_ms']=(hrtime(true)-\$start)/1e6;\$start=hrtime(true);\$summary=\$this->summarize(\$model,\$filters,\$events);self::\$timings['summary_ms']=(hrtime(true)-\$start)/1e6;return ['summary'=>\$summary,"] as $from=>$to){if(!str_contains($text,$from))throw new RuntimeException('Punto de medicion ausente');$text=str_replace($from,$to,$text);}
$file=sys_get_temp_dir().'/bovisoft-stability-profiled-dashboard.php';file_put_contents($file,$text);require $file;
$user=App\Models\User::where('email','performance@example.test')->firstOrFail();$request=Illuminate\Http\Request::create('/dashboard');$request->setUserResolver(fn()=>$user);$filters=App\Services\DashboardFilters::from($request);
(new App\Services\ProfiledDashboardInsights)->forUser($user,$filters);echo json_encode(['dashboard'=>App\Services\ProfiledDashboardInsights::$timings,'calendar'=>App\Services\ProfiledCalendarEvents::$timings]).PHP_EOL;
