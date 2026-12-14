<?php

return [
    // Every permission an admin can give to a staff member
    'list' => [
        'users.view' => 'Users',
        'residents.view' => 'Resident Registry',
        'identity.review' => 'Identity Verification',
        'permits.review' => 'Permit Management',
        'tickets.reply' => 'Ticket Messages',
        'documents.authenticate' => 'Document Records',
        'blockchain.view' => 'Blockchain Ledger',
        'contracts.view' => 'Contract Management',
        'reports.view' => 'Reports & Analytics',
        'payments.view' => 'Payments',
        'audit.view' => 'Audit Logs',
    ],

    'actions' => [
        'payments.view' => [
            'payments.confirm-cash' => 'Confirm cash payments',
            'payments.waive' => 'Waive service fees',
            'payments.refund' => 'Refund payments',
        ],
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
            'permits.approve' => 'Approve',
            'permits.reject' => 'Reject',
            'permits.resubmission' => 'Request resubmission',
            'permits.print' => 'Print',
            'permits.reissue' => 'Reissue',
            'permits.print-limit' => 'Change permit print limit',
            'permits.walk-in' => 'Create assisted walk-in applications',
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
