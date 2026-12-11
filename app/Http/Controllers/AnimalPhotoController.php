<?php
namespace App\Http\Controllers;
use App\Services\AnimalPhotos;
use Illuminate\Http\Request;
class AnimalPhotoController extends Controller {
    public function upload(Request $r,string $animal,AnimalPhotos $photos){
        $d=$r->validate(['photo_uuid'=>'required|uuid','operation_uuid'=>'required|uuid','photo'=>'required|file|max:5120']);
        try{$data=$photos->upload($r->user(),$animal,$d,file_get_contents($r->file('photo')->getRealPath()));}
        catch(\RuntimeException $e){if($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException||$e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface)throw $e;abort(503,'No se pudo confirmar la fotografía. La anterior y tus pendientes se conservan.');}
        return response()->json($data)->header('Cache-Control','no-store, private');
    }
    public function read(Request $r,string $animal,string $photo,string $kind,AnimalPhotos $photos){
        try{$bytes=$photos->read($r->user(),$animal,$photo,$kind);}catch(\RuntimeException $e){if($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException||$e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface)throw $e;abort(503,'La fotografía no está disponible temporalmente.');}
        return response($bytes)->header('Content-Type','image/jpeg')->header('Cache-Control','no-store, private')->header('X-Content-Type-Options','nosniff');
    }
}
