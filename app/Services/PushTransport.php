<?php
namespace App\Services;
use App\Models\PushSubscription;
use Minishlink\WebPush\{Subscription,WebPush};

class PushTransport {
    public function __construct(private ?\Psr\Http\Client\ClientInterface $client=null){}
    public function keys():array {
        $v=config('push.vapid');
        if(!$v['public_key']&&!$v['private_key']&&$path=config('push.key_file')){
            $real=realpath($path);$public=realpath(public_path());
            if(!$real||$public&&str_starts_with(strtolower($real),strtolower($public).DIRECTORY_SEPARATOR))throw new \RuntimeException('El archivo VAPID debe existir fuera del directorio público.');
            $keys=json_decode(file_get_contents($real),true,flags:JSON_THROW_ON_ERROR);$v['public_key']=$keys['publicKey']??null;$v['private_key']=$keys['privateKey']??null;
        }
        return $v;
    }
    public function ready():bool {
        if(!config('push.enabled'))return false;
        try{$v=$this->keys();if(!$v['subject']||!$v['public_key']||!$v['private_key'])return false;\Minishlink\WebPush\VAPID::validate(['subject'=>$v['subject'],'publicKey'=>$v['public_key'],'privateKey'=>$v['private_key']]);return true;}catch(\Throwable){return false;}
    }
    public function send(PushSubscription $subscription,array $payload):array {
        $keys=$this->keys();$push=new WebPush(['VAPID'=>['subject'=>$keys['subject'],'publicKey'=>$keys['public_key'],'privateKey'=>$keys['private_key']]],[],$this->client??new \GuzzleHttp\Client(['timeout'=>15,'allow_redirects'=>false,'connect_timeout'=>5]));
        $target=Subscription::create(['endpoint'=>$subscription->endpoint,'publicKey'=>$subscription->public_key,'authToken'=>$subscription->auth_key,'contentEncoding'=>'aes128gcm']);
        $report=$push->sendOneNotification($target,json_encode($payload,JSON_THROW_ON_ERROR),['TTL'=>86400,'urgency'=>'normal','topic'=>substr(hash('sha256',$payload['id']),0,32)]);
        return ['accepted'=>$report->isSuccess(),'expired'=>$report->isSubscriptionExpired(),'status'=>$report->getResponse()?->getStatusCode()??0];
    }
}
