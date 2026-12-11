<?php

use App\Http\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ProjectController::class, 'index'])->name('projects.index');
Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
Route::get('/projects/{project}/state', [ProjectController::class, 'state'])->name('projects.state');
Route::post('/projects/{project}/start', [ProjectController::class, 'start'])->name('projects.start');
Route::post('/projects/{project}/pause', [ProjectController::class, 'pause'])->name('projects.pause');
Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
Route::post('/projects/{project}/scenes/{scene}/regenerate', [ProjectController::class, 'regenerateScene'])->name('scenes.regenerate');
Route::post('/projects/{project}/photos/{photo}/regenerate', [ProjectController::class, 'regeneratePhoto'])->name('photos.regenerate');
Route::get('/projects/{project}/media', [ProjectController::class, 'media'])->name('media');
Route::get('/projects/{project}/videos.zip', [ProjectController::class, 'zip'])->name('projects.zip');
