etivacc/
├── app/
│   ├── bootstrap.php       # Database, sessions, auth, CSRF, audit and helper functions
│   └── layout.php          # Shared header, sidebar, page layout and flash messages
├── config/
│   └── config.php          # Local database and application configuration
├── database/
│   ├── schema.sql          # Database tables, constraints and append-only triggers
│   ├── seed_vaccines.sql   # Nine thesis antigen starter catalog
│   └── create_admin.php    # One-time local administrator creator
├── public/
│   ├── assets/
│   │   ├── app.js          # Confirmation prompts
│   │   └── style.css       # Government-office visual theme
│   ├── .htaccess
│   ├── login.php
│   ├── logout.php
│   ├── index.php           # Dashboard
│   ├── vaccines.php        # Vaccine catalog
│   ├── receive.php         # Receive stock / create batch
│   ├── batches.php         # Batch balances and expiry
│   ├── issue.php           # FEFO stock issuance
│   ├── wastage.php         # Wastage and stock adjustments
│   ├── transactions.php    # Read-only ledger
│   ├── alerts.php          # Low stock and expiry alerts
│   ├── reports.php         # CSV reports
│   ├── users.php           # Administrator user management
│   └── audit.php           # Administrator audit trail
├── storage/logs/           # Reserved for application logs
├── .htaccess
└── README.md
```

### Database import note

The schema creates append-only triggers. Re-importing `schema.sql` replaces those triggers so they remain current. The `app`, `config`, `database`, and `storage` folders contain access-denial `.htaccess` files; keep them in place. For a hardened deployment, configure the Apache virtual host document root to point directly to `etivacc/public` so application internals are outside the web root.
