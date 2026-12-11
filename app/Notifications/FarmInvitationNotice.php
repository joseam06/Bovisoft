<?php
namespace App\Notifications;
use Illuminate\Notifications\Notification;
/** Sent after commit, without persisting the raw invitation secret in a queue. */
class FarmInvitationNotice extends Notification {
    public function __construct(private string $url){}
    public function via($notifiable): array {return ['mail'];}
    public function toMail($notifiable){return AccountMail::message('Invitación para colaborar',[
        'Te invitaron a gestionar fincas en BoviSoft como veterinario.',
        'Accede con esta dirección verificada para revisar y aceptar la invitación. El enlace vence en siete días.',
        'Si no esperabas esta invitación, puedes ignorarla. No se ha concedido acceso a ningún registro.'
    ],'Revisar invitación',$this->url);}
}
