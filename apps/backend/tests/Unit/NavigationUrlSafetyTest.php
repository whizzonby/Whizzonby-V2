<?php

use App\Modules\Content\Models\NavigationItem;

it('accepts only site-relative paths and https URLs', function (?string $url, bool $safe) {
    expect(NavigationItem::isSafeUrl($url))->toBe($safe);
})->with([
    ['/contact', true],
    ['/services/cloud-devops', true],
    ['https://example.org/page', true],
    ['http://example.org', false],
    ['//evil.example', false],
    ['javascript:alert(1)', false],
    ['JAVASCRIPT:alert(1)', false],
    ['data:text/html;base64,PHNjcmlwdD4=', false],
    ['', false],
    [null, false],
]);
