<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class BlockchainHealthAlert extends Notification
{
    private const MESSAGES = [
        'worker' => ['Queue worker heartbeat overdue. Check the worker service.', 'The queue worker heartbeat is recent again.'],
        'failed' => ['Failed blockchain records need review.', 'No failed records remain for this registry.'],
        'stalled' => ['Overdue submissions need review. Check receipts before retrying.', 'No known overdue submissions remain for this registry.'],
        'balance' => ['Low issuer balance. Check funding before submitting transactions.', 'The issuer balance meets the configured reserve again.'],
        'paused' => ['The registry is paused. New permits are on hold.', 'The registry is no longer paused.'],
    ];

    public function __construct(
        private string $condition,
        private string $scope,
        private bool $open,
        private int $sequence,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'status' => $this->open ? 'info' : 'verified',
            'title' => $this->open ? 'Blockchain alert' : 'Blockchain alert resolved',
            'message' => self::MESSAGES[$this->condition][$this->open ? 0 : 1],
            'url' => route('admin.smart-contracts.index', [], false),
            'condition' => $this->condition,
            'scope' => $this->scope,
            'open' => $this->open,
            'sequence' => $this->sequence,
        ];
    }
}
