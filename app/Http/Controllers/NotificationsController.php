<?php

namespace App\Http\Controllers;

class NotificationsController extends Controller
{
    public function markAllAsRead()
    {
        auth()->user()->unreadNotifications->markAsRead();

        return redirect()->back();
    }

    public function routeTo($id)
    {
        $notification = auth()->user()->notifications->find($id);

        // Le garde-fou « if ($notification) » ne protegeait rien : la ligne
        // suivante dereferencait $notification sans condition. Cliquer sur
        // une notification supprimee, ou appartenant a quelqu'un d'autre,
        // renvoyait « Attempt to read property "data" on null ».
        if (! $notification) {
            return redirect()
                ->route('notification.index')
                ->with('error', "Cette notification n'existe plus.");
        }

        $notification->markAsRead();

        // Toutes les notifications ne portent pas d'url de destination.
        $url = $notification->data['url'] ?? null;

        if (! $url) {
            return redirect()->route('notification.index');
        }

        return redirect($url);
    }
}
