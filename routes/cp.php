<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\TargetedContent\Http\Controllers\PreviewController;

// The Control Panel preview of a Targeted Content block as a chosen visitor (#12)
Route::post('aether-targeted-content/preview', PreviewController::class)->name('aether-targeted-content.preview');
