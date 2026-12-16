<?php

return [
    // Every permission an admin can give to a staff member
    'list' => [
        'users.view' => 'Users & Roles',
        'residents.view' => 'Resident Registry',
        'identity.review' => 'Identity Verification',
        'permits.review' => 'Permits & Clearances',
        'tickets.reply' => 'Messages & Inquiries',
        'documents.authenticate' => 'Document Records',
        'blockchain.view' => 'Blockchain Ledger',
        'contracts.view' => 'Smart Contracts',
        'reports.view' => 'Reports & Analytics',
        'audit.view' => 'Audit Logs',
    ],

    'actions' => [
        'users.view' => [
            'users.add' => 'Add user',
            'users.update' => 'Update user',
            'users.manage-permissions' => 'Manage permissions',
            'users.change-status' => 'Change status',
        ],
        'residents.view' => [
            'residents.add' => 'Register residents',
            'residents.update' => 'Update resident profiles',
            'residents.verify-in-person' => 'Verify residents in person',
            'residents.issue-sign-in' => 'Issue resident sign-in details',
        ],
        'permits.review' => [
            'permits.payments' => 'Verify payments, apply discounts and collect walk-in cash',
            'permits.approve' => 'Approve',
            'permits.reject' => 'Reject',
            'permits.resubmission' => 'Request resubmission',
            'permits.print' => 'Print',
            'permits.reissue' => 'Reissue',
            'permits.print-limit' => 'Change permit print limit',
            'permits.walk-in' => 'Create and issue assisted walk-in permits',
            'permits.release' => 'Record issued document release',
        ],
        'identity.review' => [
            'identity.approve' => 'Approve',
            'identity.resubmission' => 'Request resubmission',
        ],
    ],

    // Given to new staff accounts
    'staff_defaults' => [
        'identity.review',
        'permits.review',
        'tickets.reply',
        'documents.authenticate',
    ],
];
