<?php

use App\Http\Controllers\InicioController;
use App\Http\Controllers\InstaladorController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MidiasController;
use App\Http\Controllers\RascunhosController;
use Illuminate\Support\Facades\Route;

Route::get('/', [InicioController::class, 'index'])->name('inicio');
Route::delete('/sessoes/{token}', [InicioController::class, 'revogar'])->middleware('auth')->name('sessoes.revogar');
Route::delete('/sessoes', [InicioController::class, 'revogarTodas'])->middleware('auth')->name('sessoes.revogar-todas');

Route::get('/login', [LoginController::class, 'form'])->middleware('guest')->name('login');
Route::post('/login', [LoginController::class, 'entrar'])->middleware(['guest', 'throttle:login']);
Route::post('/logout', [LoginController::class, 'sair'])->middleware('auth')->name('logout');

Route::get('/instalar', [InstaladorController::class, 'form'])->name('instalar');
Route::post('/instalar', [InstaladorController::class, 'instalar'])->middleware('throttle:instalar');

// Fase 3: rascunhos de post e mídias para publicar.
Route::middleware('auth')->group(function () {
    Route::get('/rascunhos', [RascunhosController::class, 'index'])->name('rascunhos.index');
    Route::get('/rascunhos/{id}', [RascunhosController::class, 'show'])->where('id', '[a-z0-9]{12}')->name('rascunhos.show');
    Route::post('/rascunhos/{id}/aprovar', [RascunhosController::class, 'aprovar'])->where('id', '[a-z0-9]{12}')->name('rascunhos.aprovar');
    Route::post('/rascunhos/{id}/descartar', [RascunhosController::class, 'descartar'])->where('id', '[a-z0-9]{12}')->name('rascunhos.descartar');

    Route::get('/midias', [MidiasController::class, 'index'])->name('midias.index');
    Route::post('/midias', [MidiasController::class, 'enviar'])->middleware('throttle:30,1')->name('midias.enviar');
    Route::delete('/midias/{arquivo}', [MidiasController::class, 'apagar'])->name('midias.apagar');
});
