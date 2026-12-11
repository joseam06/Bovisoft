<?php
putenv('BOVISOFT_BENCH_VERSION=current');$app=require __DIR__.'/stability-bootstrap.php';
$password=getenv('BOVISOFT_BROWSER_TEST_PASSWORD');if(!$password)throw new RuntimeException('Fictitious password required');
$user=App\Models\User::where('email','performance@example.test')->firstOrFail();
$user->forceFill(['password'=>Illuminate\Support\Facades\Hash::make($password),'email_verified_at'=>now()])->save();
echo 'Disposable benchmark identity ready; no email sent.'.PHP_EOL;
