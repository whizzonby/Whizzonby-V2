-- Separate database for the automated test suite, so `php artisan test` never touches development data.
CREATE DATABASE whizzonby_test OWNER whizzonby;
