<?php

use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\api\{ClassicSearchController, ProductController, LateModelController, DyanamicController, QualifierControllerMain};

Route::redirect('/', '/login');

// Serve Vite build assets on AWS Lambda (no Nginx/Apache in front of public/).
Route::get('/build/assets/{file}', function (string $file) {
    $path = public_path('build/assets/'.$file);

    abort_unless(is_file($path), 404);

    $mime = match (pathinfo($path, PATHINFO_EXTENSION)) {
        'css' => 'text/css; charset=utf-8',
        'js', 'mjs' => 'application/javascript; charset=utf-8',
        'svg' => 'image/svg+xml',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        default => 'application/octet-stream',
    };

    return response(file_get_contents($path), 200, [
        'Content-Type' => $mime,
        'Cache-Control' => 'public, max-age=31536000, immutable',
    ]);
})->where('file', '[A-Za-z0-9._-]+')->withoutMiddleware(['web']);

Route::middleware('auth')->group(function () {
    Route::redirect('/dashboard', '/send-notifications')->name('dashboard');

    Route::get('/send-notifications', [NotificationController::class, 'create'])->name('notifications.create');
    Route::post('/send-notifications', [NotificationController::class, 'store'])->name('notifications.store');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

Route::get('allyears', [ProductController::class,'getAllYears']);
Route::get('lateyears', [LateModelController::class,'index']);
Route::get('vehicletypeCollection', [ClassicSearchController::class,'vehicleTypeCollection']);
Route::get('technicalTips', [ClassicSearchController::class,'getTechnicalTips']);
Route::get('videos', [ClassicSearchController::class,'getTheVideos']);
Route::get('yearCollection/{vehicletypeid}/', [ClassicSearchController::class,'getYearCollection']);
Route::get('makeCollection/{vehicletypeid}/{yearVal}/', [ClassicSearchController::class,'getFilteredMakes']);
Route::get('modelCollection/{vehicletypeid}/{yearVal}/{makeVal}/', [ClassicSearchController::class,'getFilteredModels']);
Route::get('engineCollection/{baseVehicleID}/', [ClassicSearchController::class,'getFilteredEngines']);
Route::get('engineCheckCollection/{baseVehicleID}/', [ClassicSearchController::class,'checkForEngine']);
Route::get('prodApplication/{partNumber}/', [ClassicSearchController::class,'prodApplication']);
Route::get('partInterchanges/{partNumber}/', [ClassicSearchController::class,'partInterchanges']);
Route::get('partInterchangeResponse/{int_name}/{int_no}/', [ClassicSearchController::class,'interchangeResult']);
Route::get('dyanamicCollection_new/{searchterm}/', [DyanamicController::class,'index']);
Route::get('partInterchangeSuperseded/{partNumber}/', [DyanamicController::class,'partInterchangeSuperseded']);//refine
Route::get('prodapplicationCount/{partNumber}/', [ClassicSearchController::class,'prodApplicationCount']);
Route::get('statisticsApplCrossRef/{search_name}/{label}', [ClassicSearchController::class,'statisticsApplCrossRef']);//REFINE
Route::get('prodApplication1/{partNumber}/{makeID}/{modelID}/{engineConfigID}/{min}/{max}', [ClassicSearchController::class,'prodApplicationBase']);
Route::get('prodApplication_new/{partNumber}/', [ClassicSearchController::class,'prodApplicationNew']);
Route::get('productPage/{partNumber}/', [ClassicSearchController::class,'productPage']);
Route::get('productList/{baseVehicleID}/{engineID}/{qualifier_id}/{qualifier_name}/', [ClassicSearchController::class,'productListBase']);
Route::get('productList1/{baseVehicleID}/{engineID}/{qualifier_id}/{qualifier_name}/', [ClassicSearchController::class,'productList']);
Route::get('lateallresult/{year}/{id?}/{parttypename?}', [LateModelController::class,'allResult']);
Route::get('notFoundCount/{searchterm}/', [DyanamicController::class,'noResultCount']);
Route::get('vinCollection/{searchterm_vin}', [DyanamicController::class,'vinSearch']);
Route::get('qualifierCollection/{baseVehicleID}/{engineID}/{qualifierSelected}/{parttype}/{partsubtype}/', [QualifierControllerMain::class,'index']);

Route::post('postContactForm', [ClassicSearchController::class,'postContactForm']);
Route::post('allmakemodel', [ProductController::class,'allMakeModel']);
Route::post('allproducts', [ProductController::class,'allProducts']);
