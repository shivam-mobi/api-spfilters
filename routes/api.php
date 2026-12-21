<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\api\{ClassicSearchController, ProductController, LateModelController, DyanamicController, QualifierControllerMain,StatisticsController};


Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});




Route::get('vehicletypeCollection', [ClassicSearchController::class,'vehicleTypeCollection']);
Route::get('yearCollection/{vehicletypeid}/', [ClassicSearchController::class,'getYearCollection']);
Route::get('makeCollection/{vehicletypeid}/{yearVal}/', [ClassicSearchController::class,'getFilteredMakes']);
Route::get('modelCollection/{vehicletypeid}/{yearVal}/{makeVal}/', [ClassicSearchController::class,'getFilteredModels']);
Route::get('engineCollection/{baseVehicleID}/', [ClassicSearchController::class,'getFilteredEngines']);
Route::get('engineCheckCollection/{baseVehicleID}/', [ClassicSearchController::class,'checkForEngine']);


Route::get('qualifierCollection/{baseVehicleID}/{engineID}/{qualifierSelected}/{parttype}/{partsubtype}/', [QualifierControllerMain::class,'index']);
Route::get('productList/{baseVehicleID}/{engineID}/{qualifier_id}/{qualifier_name}/', [ClassicSearchController::class,'productListBase']);
Route::get('productList1/{baseVehicleID}/{engineID}/{qualifier_id}/{qualifier_name}/', [ClassicSearchController::class,'productList']);

Route::get('dyanamicCollection_new/{searchterm}/', [DyanamicController::class,'index']);
Route::get('dyanamicCollection/pt/{searchterm}', [DyanamicController::class,'parttype']);
Route::get('notFoundCount/{searchterm}/', [DyanamicController::class,'noResultCount']);



Route::get('partInterchanges/{partNumber}/', [ClassicSearchController::class,'partInterchanges']);
Route::get('partInterchangeResponse/{int_name}/{int_no}/', [ClassicSearchController::class,'interchangeResult']);
Route::get('partInterchangeSuperseded/{partNumber}/', [DyanamicController::class,'partInterchangeSuperseded']);//refine

Route::get('prodapplicationCount/{partNumber}/', [ClassicSearchController::class,'prodApplicationCount']);
Route::get('prodApplication_new/{partNumber}/', [ClassicSearchController::class,'prodApplicationNew']);
Route::get('productPage/{partNumber}/', [ClassicSearchController::class,'productPage']);

Route::get('vinCollection/{searchterm_vin}', [DyanamicController::class,'vinSearch']);

Route::get('allyears', [ProductController::class,'getAllYears']);
Route::post('allmakemodel', [ProductController::class,'allMakeModel']);
Route::post('allproducts', [ProductController::class,'allProducts']);


Route::get('lateyears', [LateModelController::class,'index']);
Route::get('lateallresult/{year}/{id?}/{parttypename?}', [LateModelController::class,'allResult']);

Route::post('StatisticsAppCrossRef', [StatisticsController::class, 'index']);

Route::post('insertDeviceTokens', [StatisticsController::class, 'insert_device_tokens'])
    ->middleware('throttle:strict');

