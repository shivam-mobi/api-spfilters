<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\api\{ClassicSearchController, ProductController, LateModelController, DyanamicController, QualifierControllerMain, StatisticsController};

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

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

Route::get('/send_notifications', function () {
    return view('send_notifications');
});

Route::get('getDeviceTokens', [StatisticsController::class, 'get_device_tokens']);

Route::get('getBearerToken', [StatisticsController::class, 'get_bearer_token']);