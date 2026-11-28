<?php

namespace Modules\Users\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(protected string $url) {}

    /**
     * Get the notification's delivery channels.
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject(trans('auth::notifications.reset_password.subject'))
            ->greeting(trans('auth::notifications.reset_password.greeting', ['name' => $notifiable->name]))
            ->line(trans('auth::notifications.reset_password.body'))
            ->line(trans('auth::notifications.reset_password.outro'))
            ->action('auth::notifications.reset_password.button', $this->url)
            ->line('auth::notifications.reset_password.note');
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray($notifiable): array
    {
        return [];
    }
}
