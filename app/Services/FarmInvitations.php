<?php
namespace App\Services;
use App\Models\{FarmInvitation,FarmMembership,User};
use App\Notifications\FarmInvitationNotice;
use Illuminate\Support\Facades\{DB,Notification,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FarmInvitations {
    public function owner(User $owner): void {abort_unless($owner->isOwner(),404);}
    private function farms(User $owner,array $ids): array {
        $ids=array_values(array_unique(array_map('intval',$ids)));sort($ids);
        abort_unless(count($ids)>0&&app(FarmAccess::class)->farms($owner)->whereIn('id',$ids)->count()===count($ids),404);
        return $ids;
    }
    public function send(User $owner,array $input,?string $id=null): FarmInvitation {
        $this->owner($owner);
        $data=Validator::make($input,['email'=>'required|email:rfc|max:255','farm_ids'=>'required|array|min:1|max:100',
            'farm_ids.*'=>'required|integer|min:1','version'=>'nullable|integer|min:1'])->validate();
        $email=User::normalizeEmail($data['email']);
        abort_if($email===$owner->email_identity,422,'Utiliza el correo del veterinario.');
        return DB::transaction(function()use($owner,$data,$email,$id){
            User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $ids=$this->farms($owner,$data['farm_ids']);
            $q=FarmInvitation::where('owner_id',$owner->id)->lockForUpdate();
            $invite=$id?$q->whereKey($id)->firstOrFail():$q->where('active_identity',$email)->first();
            if($id)abort_unless($invite->status==='pending'&&$invite->email_identity===$email&&(int)($data['version']??0)===$invite->version,409,'La invitación cambió. Revisa su estado.');
            if($invite&&$invite->sent_at->greaterThan(now()->subMinute()))throw ValidationException::withMessages(['email'=>'Espera un minuto antes de reenviar la invitación.']);
            $before=$invite?['status'=>$invite->status,'farm_ids'=>$invite->farm_ids]:null;
            $token=bin2hex(random_bytes(32));$version=$invite?$invite->version+1:1;
            $invite??=new FarmInvitation;
            $invite->forceFill(['id'=>$invite->id??(string)Str::uuid(),'owner_id'=>$owner->id,'email_identity'=>$email,
                'active_identity'=>$email,'farm_ids'=>$ids,'status'=>'pending','token_hash'=>hash('sha256',$token),
                'version'=>$version,'expires_at'=>now()->addDays(7),'sent_at'=>now(),'resolved_at'=>null,'accepted_by'=>null,'mail_status'=>'pending'])->save();
            app(AuditTrail::class)->administrative($owner,$owner,null,'invitaciones',$before?'resend':'invite',$invite->id,$version,$before,['status'=>'pending','farm_ids'=>$ids]);
            $url=route('invitations.link',['invitation'=>$invite->id,'token'=>$token]);
            DB::afterCommit(function()use($email,$url,$invite,$version){
                $state='sent';
                try{Notification::route('mail',$email)->notify(new FarmInvitationNotice($url));}
                catch(\Throwable){$state='failed';report(new \RuntimeException('No se pudo enviar una invitación de colaboración; puede reenviarse desde el panel.'));}
                FarmInvitation::whereKey($invite->id)->where('version',$version)->update(['mail_status'=>$state]);
            });
            return $invite;
        },5);
    }
    public function inbox(User $actor){
        return FarmInvitation::where('email_identity',$actor->email_identity)->where('status','pending')->where('expires_at','>',now());
    }
    public function resolve(User $actor,string $id,bool $accept): FarmInvitation {
        return app(AuditContext::class)->run($actor,fn()=>$this->resolveConfirmed($actor,$id,$accept));
    }
    private function resolveConfirmed(User $actor,string $id,bool $accept): FarmInvitation {
        abort_unless($actor->isVeterinarian()&&$actor->hasVerifiedEmail(),403,'Necesitas una cuenta de veterinario con este correo verificado.');
        return DB::transaction(function()use($actor,$id,$accept){
            $actor=User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->isVeterinarian()&&$actor->hasVerifiedEmail(),403);
            $invite=$this->inbox($actor)->whereKey($id)->lockForUpdate()->firstOrFail();
            if($accept){
                $owner=User::whereKey($invite->owner_id)->firstOrFail();$this->owner($owner);
                $ids=$this->farms($owner,$invite->farm_ids);
                app(AuditContext::class)->run($actor,function()use($ids,$owner,$actor){foreach($ids as $farm)app(FarmAccess::class)->grant($owner,$actor,$farm);});
            }
            $invite->forceFill(['status'=>$accept?'accepted':'declined','active_identity'=>null,'resolved_at'=>now(),
                'accepted_by'=>$accept?$actor->id:null,'version'=>$invite->version+1])->save();
            app(AuditTrail::class)->administrative(User::findOrFail($invite->owner_id),$actor,null,'invitaciones',$accept?'accept':'decline',$invite->id,$invite->version,['status'=>'pending'],['status'=>$invite->status,'farm_ids'=>$invite->farm_ids]);
            return $invite;
        },5);
    }
    public function cancel(User $owner,string $id,int $version): void {
        $this->owner($owner);
        DB::transaction(function()use($owner,$id,$version){
            $invite=FarmInvitation::where('owner_id',$owner->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($invite->status==='pending'&&$invite->version===$version,409,'La invitación cambió.');
            $invite->forceFill(['status'=>'cancelled','active_identity'=>null,'resolved_at'=>now(),'version'=>$version+1])->save();
            app(AuditTrail::class)->administrative($owner,$owner,null,'invitaciones','cancel',$invite->id,$invite->version,['status'=>'pending'],['status'=>'cancelled','farm_ids'=>$invite->farm_ids]);
        },5);
    }
    public function assignKnown(User $owner,User $vet,int $farm): void {
        $this->owner($owner);
        $known=FarmInvitation::where('owner_id',$owner->id)->where('accepted_by',$vet->id)->where('status','accepted')->exists()
            || FarmMembership::where('user_id',$vet->id)->whereNotNull('accepted_at')->whereHas('finca',fn($q)=>$q->where('user_id',$owner->id))->exists();
        abort_unless($known,404);
        app(FarmAccess::class)->grant($owner,$vet,$farm);
    }
}
