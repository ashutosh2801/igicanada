<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\StorefrontBrand;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RetailPaymentConfirmed extends Notification
{
    use Queueable;

    /** The retail site the customer paid on, captured while the customer is on it. */
    public StorefrontBrand $site;

    public function __construct(public Order $order)
    {
        $this->site = StorefrontBrand::retail();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brand = $this->site->name;

        return (new MailMessage)
            ->from(config('mail.from.address'), $brand)
            ->subject("Payment received for {$this->order->order_number}")
            ->greeting('Payment received')
            ->line("Your {$brand} order is now being prepared.")
            ->line('Paid total: $'.$this->order->total.' '.$this->order->currency)
            ->line('Order number: '.$this->order->order_number)
            ->action('View order', $this->order->customerUrl())
            ->salutation("Regards,  \n{$brand}")
            ->markdown('mail.branded', ['brandName' => $brand, 'brandUrl' => $this->site->url]);
    }
}
