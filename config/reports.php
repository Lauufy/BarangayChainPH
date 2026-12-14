<?php

return [
    'categories' => [
        'requests' => [
            'label' => 'Service Requests',
            'datasets' => [
                'requests-summary' => 'Request summary',
                'requests-trends' => 'Application trends',
                'permit-types' => 'Permit type breakdown',
            ],
        ],
        'payments' => [
            'label' => 'Payments',
            'datasets' => [
                'payment-totals' => 'Payment totals (PHP)',
                'payment-breakdown' => 'Collections by service and method (PHP)',
            ],
        ],
        'citizens' => [
            'label' => 'Citizens & KYC',
            'datasets' => [
                'identity-status' => 'Citizen Verification',
                'citizen-registrations' => 'Citizen registrations',
            ],
        ],
        'verification' => [
            'label' => 'Verification & Ledger',
            'datasets' => [
                'document-results' => 'Document Verification',
                'latest-document-results' => 'Latest verification results',
                'blockchain-activity' => 'Transaction activity',
                'ledger' => 'Blockchain Transactions',
            ],
        ],
        'staff' => [
            'label' => 'Staff Performance',
            'datasets' => [
                'staff-decisions' => 'Decisions by staff member',
                'staff-workload' => 'Open workload by staff member',
            ],
        ],
        'insights' => [
            'label' => 'Insights',
            'datasets' => ['insights' => 'Report insights'],
        ],
    ],
    'thresholds' => [
        // Backlog alerts include pending or processing requests older than this many days.
        'backlog_days' => 3,
        // High rejection rates are strict-greater-than percentages after reaching the minimum sample size.
        'rejection_rate_percent' => 30,
        'rejection_minimum_requests' => 10,
        'blockchain_pending_minutes' => 30,
    ],
];
