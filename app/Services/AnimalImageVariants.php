<?php
namespace App\Services;
use Illuminate\Validation\ValidationException;
class AnimalImageVariants {
    private function invalid():never {throw ValidationException::withMessages(['photo'=>'Selecciona una imagen JPG, PNG, WebP o GIF de hasta 5 MB, 4096 píxeles por lado y 12 millones de píxeles.']);}
    public function make(string $bytes):array {
        if(strlen($bytes)>5*1024*1024)$this->invalid();$info=@getimagesizefromstring($bytes);
        if(!$info||!in_array($info['mime']??'',['image/jpeg','image/png','image/webp','image/gif'],true)||max($info[0],$info[1])>4096||$info[0]*$info[1]>12000000)$this->invalid();
        $source=@imagecreatefromstring($bytes);if(!$source)$this->invalid();
        try{
            if(($info['mime']??'')==='image/jpeg'&&function_exists('exif_read_data')){
                $stream=fopen('php://temp','w+b');try{fwrite($stream,$bytes);rewind($stream);$exif=@exif_read_data($stream);$orientation=(int)($exif['Orientation']??1);}finally{fclose($stream);}
                $angle=match($orientation){3=>180,5,6,7=>-90,8=>90,default=>0};
                if($angle){$rotated=imagerotate($source,$angle,0);if(!$rotated)$this->invalid();imagedestroy($source);$source=$rotated;}
                if(in_array($orientation,[2,4,5,7],true))imageflip($source,in_array($orientation,[2,5],true)?IMG_FLIP_HORIZONTAL:IMG_FLIP_VERTICAL);
            }
            $result=[];
            foreach(['main'=>[1600,82],'thumb'=>[256,75]] as $kind=>[$limit,$quality]){
                $scale=min(1,$limit/max(imagesx($source),imagesy($source)));$width=max(1,(int)round(imagesx($source)*$scale));$height=max(1,(int)round(imagesy($source)*$scale));
                $target=imagecreatetruecolor($width,$height);imagefill($target,0,0,imagecolorallocate($target,255,255,255));
                try{imagecopyresampled($target,$source,0,0,0,0,$width,$height,imagesx($source),imagesy($source));ob_start();try{if(!imagejpeg($target,null,$quality))$this->invalid();$out=ob_get_contents();}finally{ob_end_clean();}}finally{imagedestroy($target);}
                $result[$kind]=['bytes'=>$out,'sha256'=>hash('sha256',$out),'width'=>$width,'height'=>$height,'size'=>strlen($out)];
            }
            return $result;
        }finally{imagedestroy($source);}
    }
}
