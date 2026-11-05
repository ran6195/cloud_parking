<?php

use App\Http\Controllers\LeadController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/robots.txt', [RobotsController::class, 'index'])->name('robots');

Route::post('/contatti', [LeadController::class, 'store'])->name('leads.store');

// Link "annulla" delle email di conferma del motore (ENGINE_CANCELLATION_URL).
Route::get('/prenotazione/annulla/{token}', fn () => response()->view('pages.cancellation')->header('X-Robots-Tag', 'noindex, nofollow'))
    ->where('token', '[a-f0-9]{64}')
    ->name('booking.cancel');

Route::get('/{slug}', [PageController::class, 'show'])
    // api/ è riservato al motore prenotazioni (/api/v1): le pagine CMS non lo intercettano
    ->where('slug', '(?!api/)[a-z0-9\-\/]+')
    ->name('page.show');
