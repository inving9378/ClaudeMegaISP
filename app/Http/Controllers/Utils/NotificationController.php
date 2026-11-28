<?php

namespace App\Http\Controllers\Utils;

use App\Modules\Addons\Hub\Services\Correo;
use App\Http\Controllers\Controller;
use App\Mail\NotificateCrm;
use App\Modules\Core\CRM\Models\Crm;
use App\Models\Receipt;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function sendNotificationCrm(Request  $request, $id)
    {
        $input = $request->validate([
            "message-notificate-crm" => "required",
            "email-notificate-crm" => "required|email",
            "subject-notificate-crm" => "required",
        ]);

        dispatch(function () use ($input, $id) {
            Crm::findOrFail($id)->log_activities()->create([
                'user_id' => $this->userAutenticated()->id,
                'type' => 'send_email_notification',
                'data' => json_encode($input)
            ]);
            Correo::enviar('crm.correo', $input['email-notificate-crm'], new NotificateCrm($input, $id));
        })->afterResponse();
        return true;
    }

    public function readAll()
    {
        $user = $this->userAutenticated();
        foreach ($user->unreadNotifications as $notification) {
            $notification->markAsRead();
        }
        return redirect()->back();
    }

    public function readNotification($id)
    {
        $user = $this->userAutenticated();
        // Solo entre las notificaciones del propio usuario: inexistente y ajena dan el mismo 404.
        $notification = $user->notifications()->where('id', $id)->first();
        abort_if(!$notification, 404);
        if ($notification->read_at === null) {
            $notification->markAsRead();
        }
        return redirect()->back();
    }

    /**
     * Conteo + lista de notificaciones del usuario logueado, para el poller del badge
     * de la campana (item #9990615). Reusa userNotification() (misma fuente que llena
     * $notifications en el topbar), no duplica la query.
     */
    public function count()
    {
        $notifications = $this->userNotification();
        return response()->json([
            'count' => $this->notificationsTotal,
            'notifications' => array_values($notifications),
        ]);
    }

    public function userAutenticated()
    {
        return Auth::user();
    }
}
