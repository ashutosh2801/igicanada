<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\StorefrontBrand;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RetailOrderSubmitted extends Notification
{
    use Queueable;

    /** The retail site the order was placed on, captured while the customer is on it. */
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
        $this->order->loadMissing('items');

        $pdf = Pdf::loadView('pdf.invoice', [
            'order' => $this->order,
            'company' => config('commerce.company'),
        ])->setPaper('letter')->output();

        $brand = $this->site->name;

        return (new MailMessage)
            ->from(config('mail.from.address'), $brand)
            ->subject("{$brand} order {$this->order->order_number} received")
            ->greeting('Thank you for your order!')
            ->line($this->order->payment_method === 'paypal'
                ? 'Your order has been created and is awaiting PayPal payment.'
                : 'Your order has been received. Our team will contact you with payment instructions.')
            ->line('Order total: $'.$this->order->total.' '.$this->order->currency)
            ->line('Order number: '.$this->order->order_number)
            ->action('View order', $this->order->customerUrl())
            ->attachData($pdf, str_replace(' ', '-', $brand)."-{$this->order->order_number}.pdf", [
                'mime' => 'application/pdf',
            ])
            ->line("Thank you for shopping with {$brand}.")
            ->salutation("Regards,  \n{$brand}")
            ->markdown('mail.branded', ['brandName' => $brand, 'brandUrl' => $this->site->url]);
    }
}
