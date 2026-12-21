<?php

namespace App\Notifications;

use App\CollectionSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CollectionSubscriptionPaymentCompleted extends Notification
{
    use Queueable;

    protected CollectionSubscription $subscription;

    public function __construct(CollectionSubscription $subscription)
    {
        $this->subscription = $subscription;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $collection = $this->subscription->collection;
        $payload = json_decode($this->subscription->payment_payload ?? '{}', true) ?: [];
        $isItemPurchase = !empty($payload['purchase_scope']);
        $isLifetime = array_key_exists('validity_days', $payload) && $payload['validity_days'] === null;
        $validTill = $this->subscription->till_date
            ? $this->subscription->till_date->format('d-m-Y')
            : ($isLifetime ? 'Lifetime' : 'N/A');

        $currency = strtoupper(trim((string) ($payload['currency'] ?? 'INR')));
        $actionLabel = $isItemPurchase ? 'View My Purchases' : 'Open Collection';
        $actionUrl = $isItemPurchase ? url('/my-purchases') : url('/collection/' . $collection->id);

        return (new MailMessage)
            ->subject('Your subscription payment was received')
            ->greeting('Hello ' . ($notifiable->name ?: 'User') . ',')
            ->line('Your payment for ' . $collection->name . ' was recorded successfully.')
            ->line('Challan: ' . $this->subscription->challan)
            ->line('Amount: ' . $currency . ' ' . number_format((float) $this->subscription->amount, 2))
            ->line('Access is valid until: ' . $validTill)
            ->action($actionLabel, $actionUrl)
            ->line('If you did not expect this message, please contact your administrator.');
    }
}