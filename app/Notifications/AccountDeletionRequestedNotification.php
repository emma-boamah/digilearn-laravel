<?php

namespace App\Notifications;

use App\Models\AccountDeletionRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class AccountDeletionRequestedNotification extends Notification
{
    use Queueable;

    public AccountDeletionRequest $deletionRequest;

    public function __construct(AccountDeletionRequest $deletionRequest)
    {
        $this->deletionRequest = $deletionRequest;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $scopeLabel = $this->deletionRequest->scope === 'tutor_profile' ? 'Tutor Profile Deletion' : 'Full Account Deletion';

        return (new MailMessage)
            ->subject("Account Deletion Request ({$scopeLabel})")
            ->greeting("Hello {$notifiable->name},")
            ->line("An account deletion request has been submitted for **{$this->deletionRequest->email}**.")
            ->line("Requested scope: **{$scopeLabel}**")
            ->action('Review Deletion Requests', route('admin.account-deletions.index'));
    }

    public function toDatabase(object $notifiable): array
    {
        $scopeLabel = $this->deletionRequest->scope === 'tutor_profile' ? 'Tutor Profile' : 'Full Account';

        return [
            'id' => (string) Str::uuid(),
            'title' => 'Account Deletion Request',
            'message' => "{$this->deletionRequest->email} requested deletion ({$scopeLabel}).",
            'url' => route('admin.account-deletions.index'),
            'account_deletion_request_id' => $this->deletionRequest->id,
            'type' => 'account_deletion_request',
        ];
    }
}
