<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function edit()
    {
        $user=Auth::user();$farms=app(\App\Services\FarmAccess::class)->farms($user);
        $bindings=(clone $farms)->with('user:id,name')->orderBy('nombre')->paginate(12,['fincas.*'],'vinculos');
        $collaborators=$user->isOwner()?\App\Models\FarmMembership::whereIn('finca_id',(clone $farms)->select('fincas.id'))->where('status','active')->whereNotNull('accepted_at')->whereNull('revoked_at')->distinct()->count('user_id'):null;
        return view('profile.edit', [
            'user' => $user,'bindings'=>$bindings,'collaborators'=>$collaborators,
            'offlineProfile' => \App\Models\WorkspaceProfile::firstOrCreate(['user_id'=>Auth::id()], ['name'=>Auth::user()->name]),
        ]);
    }

    public function update(Request $request)
    {
        app(\App\Actions\Fortify\UpdateUserProfileInformation::class)->update($request->user(),$request->all());

        return back()->with('success', 'Información actualizada correctamente.');
    }

    public function updatePassword(Request $request)
    {
        app(\App\Actions\Fortify\UpdateUserPassword::class)->update($request->user(),$request->all());

        return redirect()->route('profile.edit')->with('success_password', 'Contraseña actualizada correctamente.');
    }

    public function updatePhoto(Request $request)
    {
        $request->validate(['photo'=>['required','string','max:7340032']]);
        app(\App\Services\ProfilePhotos::class)->fromDataUri($request->user(),$request->string('photo')->toString());
        return back()->with('success','Foto de perfil actualizada correctamente.');
    }

    public function deletePhoto(Request $request)
    {
        $request->user()->deleteProfilePhoto();
        return back()->with('success','Foto de perfil eliminada.');
    }
    public function showPhoto(Request $request)
    {
        try{$bytes=app(\App\Services\ProfilePhotos::class)->read($request->user());}
        catch(\Throwable){return response('',503)->header('Cache-Control','no-store, private');}
        $info=$bytes?@getimagesizefromstring($bytes):false;
        if(!$info||!in_array($info['mime']??'',['image/jpeg','image/png','image/gif','image/webp']))return response('',404)->header('Cache-Control','no-store, private');
        return response($bytes)->header('Content-Type',$info['mime'])->header('Cache-Control','no-store, private')->header('X-Content-Type-Options','nosniff')->header('Content-Security-Policy',"default-src 'none'; sandbox");
    }
}
