<?php

namespace App\Http\Traits;

use App\Http\Repository\TaskRepository;
use App\Services\FormatDateService;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Exception;

trait UserTrait
{
    use NotificationTrait;

    /** Avisos sin leer que se pintan en la campana; el resto solo cuenta en el total (#2073). */
    protected $topeCampana = 50;

    /** Total de avisos sin leer visibles en la última llamada a userNotification(). */
    protected $notificationsTotal = 0;

    public function userAutenticated()
    {
        return Auth::user();
    }

    public function userNotification()
    {
        $repo = new TaskRepository();
        $user = $this->userAutenticated();
        $notifications = [];
        $taskIds = [];
        // Solo las columnas que se usan y sin hidratar modelos: un usuario del personal acumula
        // miles sin leer y casi todas se descartan abajo (#2069).
        $unread = $user->unreadNotifications()->toBase()->get(['id', 'type', 'data']);
        foreach ($unread as $notification) {
            $data = $this->getNotificationAttributes(
                (object) ['data' => json_decode($notification->data ?? '', true)]
            );
            if ($data) {
                $notifications[] = [
                    'id' => $notification->id,
                    'type' => $notification->type,
                    'model' => $data,
                ];
                if(isset($data['task_id'])){
                    $taskIds[] = $data['task_id'];
                }
            }
        }

        $tasksStartingToday = !empty($taskIds) ? $repo->getStartingTodayTasks($taskIds) : [];

        $total = 0;
        $filtered = [];
        foreach ($notifications as $notification) {
            if (isset($notification['model']['task_id'])
                && !in_array((int) $notification['model']['task_id'], $tasksStartingToday)) {
                continue;
            }
            // Vienen de la más reciente a la más antigua. Nada se marca ni se borra.
            if (++$total > $this->topeCampana) {
                continue;
            }
            // El texto relativo de la fecha se arma solo para las que sí se muestran.
            $data = $notification['model'];
            $filtered[] = $notification + [
                'reported_by' => $data['reporter'] ?? '',
                'topic' => $data['topic'] ?? '',
                'created_at' => Carbon::parse($data['created_at'])->diffForHumans()
            ];
        }

        $notifications = $filtered;
        $this->data['notifications'] = $notifications;
        $this->notificationsTotal = $total;
        view()->share('notificationsTotal', $total);

        return $notifications;
    }


    public function getIsTaskToDay($taskDateStart)
    {
        $formatDateService = new FormatDateService($taskDateStart);
        $date = $formatDateService->formatDate();
        try {
            return Carbon::now()->startOfDay() == Carbon::parse($date)->startOfDay();
        } catch (Exception $e) {
            return false;
        }
    }
}
