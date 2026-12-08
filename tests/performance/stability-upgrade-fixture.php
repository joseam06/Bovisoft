<?php
$app=require __DIR__.'/stability-bootstrap.php';
use App\Models\{User,WorkspaceProfile};
use Illuminate\Support\Facades\Storage;
$user=User::where('email','performance@example.test')->firstOrFail();
$image=imagecreatetruecolor(24,24);imagefill($image,0,0,imagecolorallocate($image,180,20,20));ob_start();imagejpeg($image);$bytes=ob_get_clean();imagedestroy($image);
$path='profile_photos/'.$user->id.'_stability_upgrade.jpg';Storage::disk('public')->put($path,$bytes);
$user->forceFill(['profile_photo_path'=>$path])->save();
$profile=WorkspaceProfile::firstOrCreate(['user_id'=>$user->id],['name'=>$user->name]);
$profile->forceFill(['dashboard_preferences'=>['focus'=>'leche','widgets'=>['animales','produccion','agenda']]])->save();
echo json_encode(['photo_sha256'=>hash('sha256',$bytes),'user_id'=>$user->id,'photo_reference'=>$path,'preferences'=>$profile->dashboard_preferences]);
