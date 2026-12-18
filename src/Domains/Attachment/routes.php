<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Heckler\Domains\Attachment\Http\Controllers\AttachmentController;

Route::get('reports/{report:reference}/attachments/{attachment}', [AttachmentController::class, 'show'])
    ->name('attachments.show');
