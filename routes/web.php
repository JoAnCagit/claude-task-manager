<?php

use App\Http\Controllers\SkillInstallerController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::get('claude/instalar', SkillInstallerController::class)
    ->middleware('throttle:30,1')
    ->name(SkillInstallerController::ROUTE);
