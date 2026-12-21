<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Controllers\api\ResponseController as ResponseController;
use App\Models\{VehicleTypeGroup, BaseVehicle, Vehicle, Application, PartInterchangeMapper};
use Illuminate\Support\Facades\{DB, Log};
use Mail;

class ClassicSearchController extends ResponseController
{
    public static $aces_vcdb = 'vcdb';
    public static $main_db = 'mysql';
    protected $pro;

    protected $image_path;
    protected $default_path;

    public function __construct()
    {
        $this->pro = config('global.databases.pro');
        $this->vcdb = config('global.databases.vcdb');
        $this->image_path = config('global.databases.imagepath');
        $this->default_path = config('global.databases.defaultpath');
    }

    public function vehicleTypeCollection(Request $request)
    {
        $data = VehicleTypeGroup::on('vcdb')->select('VehicleTypeGroupID as vehicletypeID', 'VehicleTypeGroupName as vehicletype')
            ->orderByRaw('FIELD(VehicleTypeGroupID,2,8,7)')
            ->get();
        return json_encode($data);
        //return $this->sendResponse($response, 'success');     
    }


    public function getYearCollection(Request $request, $vehicletypeid)
    {
        if (isset($vehicletypeid) && !empty($vehicletypeid)) {
            $data = BaseVehicle::on('vcdb')->select('basevehicle.YearID as year')->distinct()
                ->join('model', 'basevehicle.ModelID', '=', 'model.ModelID')
                ->join('vehicletype', 'model.VehicleTypeID', '=', 'vehicletype.VehicleTypeID')
                ->where('vehicletype.VehicleTypeGroupID', $vehicletypeid)
                ->groupBy('basevehicle.YearID')
                ->orderBy('basevehicle.YearID', 'DESC')
                ->get();

            return json_encode($data);
            //return $this->sendResponse($data, 'success'); 
        }
        return $this->sendError('Invalid vehicle type id');

    }

    public function getFilteredMakes(Request $request, $vehicletypeid, $yearVal)
    {
        $data = BaseVehicle::on('vcdb')
            ->select('make.MakeID as MakeID', 'make.MakeName as make')->distinct()
            ->join('make', 'basevehicle.MakeID', '=', 'make.MakeID')
            ->join('model', 'basevehicle.ModelID', '=', 'model.ModelID')
            ->join('vehicletype', 'model.VehicleTypeID', '=', 'vehicletype.VehicleTypeID')
            ->where('vehicletype.VehicleTypeGroupID', $vehicletypeid)
            ->where('basevehicle.YearID', $yearVal)
            ->groupBy('make.MakeName')
            ->orderBy('make.MakeName', 'ASC')
            ->get();

        // return $this->sendResponse($data, 'success');
        return json_encode($data);
    }

    public function getFilteredModels(Request $request, $vehicletypeid, $yearVal, $makeVal)
    {
        $data = BaseVehicle::on('vcdb')
            ->select('model.ModelName as model', 'basevehicle.BaseVehicleID')->distinct()
            ->join('model', 'basevehicle.ModelID', '=', 'model.ModelID')
            ->join('vehicletype', 'model.VehicleTypeID', '=', 'vehicletype.VehicleTypeID')
            ->where('vehicletype.VehicleTypeGroupID', $vehicletypeid)
            ->where('basevehicle.YearID', $yearVal)
            ->where('basevehicle.MakeID', $makeVal)
            ->groupBy('model.ModelName')
            ->orderBy('model.ModelName', 'ASC')
            ->get();
        // return $this->sendResponse($data, 'success');
        return json_encode($data);
    }



    public function getFilteredEngines(Request $request, $baseVehicleId)
    {
        //send EngineBaseID as EngineConfigID(as EngineConfigID label used in frontend)

        $results = Vehicle::on('vcdb')
            ->select(DB::raw("CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L')) AS engine,GROUP_CONCAT(DISTINCT eb.EngineBaseID) as EngineConfigID"))
            ->join('vehicletoengineconfig as vtec', function ($join) use ($baseVehicleId) {
                $join->on('vehicle.VehicleID', '=', 'vtec.VehicleID');
                $join->where('vehicle.BaseVehicleID', '=', "$baseVehicleId");
            })
            ->join('engineconfig as ec', 'vtec.EngineConfigID', '=', 'ec.EngineConfigID')
            ->join('enginebase as eb', 'ec.EngineBaseID', '=', 'eb.EngineBaseID')
            ->leftJoin($this->pro . '.fueltype_web_display_mappings as ft', 'ec.FuelTypeID', '=', 'ft.FuelTypeID')
            ->groupBy('engine')
            ->get();

        // return $this->sendResponse($results, 'success');
        return json_encode($results);
    }


    public function checkForEngine(Request $request, $baseVehicleId)
    {
        //send EngineBaseID as EngineConfigID(as EngineConfigID label used in frontend)
        $getEngine = BaseVehicle::on('vcdb')
            ->select(DB::raw("GROUP_CONCAT(DISTINCT eb.EngineBaseID) as EngineConfigID,CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L')) AS engine"))
            ->join('vehicle as v', 'basevehicle.BaseVehicleID', '=', 'v.BaseVehicleID')
            ->join('vehicletoengineconfig as vtec', 'v.VehicleID', '=', 'vtec.VehicleID')
            ->join('engineconfig as ec', 'vtec.EngineConfigID', '=', 'ec.EngineConfigID')
            ->join('enginebase as eb', 'ec.EngineBaseID', '=', 'eb.EngineBaseID')
            ->leftJoin($this->pro . '.fueltype_web_display_mappings as ft', 'ec.FuelTypeID', '=', 'ft.FuelTypeID')
            ->where('basevehicle.BaseVehicleID', $baseVehicleId)
            ->groupBy('engine')
            ->orderBy('engine')
            ->get();



        if ($getEngine->isNotEmpty()) {
            foreach ($getEngine as $key => $value) {
                if ($value->engine == "") {
                    $value->engine = "-L";
                }
            }
        }

        return json_encode($getEngine);
        //return $this->sendResponse($getEngine, 'success');
    }

    //Interchanges API
    public function partInterchanges(Request $request, $partNumber)
    {

        $partNumber = urldecode($partNumber);

        // $results["product"] = PartInterchangeMapper::select("partInterchange_mapper.partIntPartNumber","ib.interchange_name")
        //             ->join('Interchangename_brandcode_mapper as ib', 'partInterchange_mapper.InterchangeNotes', '=', 'ib.id')
        //             ->where('partInterchange_mapper.partNumber', $partNumber)
        //             ->orderBy('ib.interchange_name')
        //             ->get();
        $results["product"] = PartInterchangeMapper::on('mysql')
            ->select("partInterchange_mapper.partIntPartNumber", "ib.BrandName as interchange_name")
            // ->join('Interchangename_brandcode_mapper as ib', 'partInterchange_mapper.BrandCodeID', '=', 'ib.id')
            ->join('Interchangename_brandcode_mapper as ib', function ($join) {
                $join->on('partInterchange_mapper.partIntBrandID', '=', 'ib.BrandID')
                    ->on('partInterchange_mapper.partIntSubBrandID', '<=>', 'ib.SubBrandID');
            })
            ->join('partNumberInfo as pni', 'partInterchange_mapper.part_id', '=', 'pni.part_id')
            ->where('pni.partNumber', $partNumber)
            ->groupBy('partInterchange_mapper.partIntPartNumber')
            ->groupBy('ib.BrandName')
            ->orderBy('ib.BrandName')
            ->get();
        //    return $this->sendResponse($results, 'success');
        return json_encode($results);
    }

    public function interchangeResult(Request $request, $intName, $intNo)
    {
        // $results['res'] = PartInterchangeMapper::select("partInterchange_mapper.partNumber","partInterchange_mapper.partIntPartNumber","ib.interchange_name")
        //         ->join('Interchangename_brandcode_mapper as ib', 'partInterchange_mapper.InterchangeNotes', '=', 'ib.id')
        //         ->where('partInterchange_mapper.partIntPartNumber', $intName)
        //         ->where('partInterchange_mapper.InterchangeNotes', $intNo)
        //         ->get();
        $results['res'] = PartInterchangeMapper::on('mysql')
            ->select("pni.partNumber", "partInterchange_mapper.partIntPartNumber", "ib.BrandName as interchange_name")
            ->join('Interchangename_brandcode_mapper as ib', function ($join) {
                $join->on('partInterchange_mapper.partIntBrandID', '=', 'ib.BrandID')
                    ->on('partInterchange_mapper.partIntSubBrandID', '<=>', 'ib.SubBrandID');
            })
            ->join('partNumberInfo as pni', 'partInterchange_mapper.part_id', '=', 'pni.part_id')
            ->where('partInterchange_mapper.partIntPartNumber', $intName)
            ->where('ib.id', $intNo)
            ->groupBy('partInterchange_mapper.partIntPartNumber')
            ->groupBy('ib.BrandName')
            ->groupBy('pni.partNumber')
            ->get();
        // return $this->sendResponse($results, 'success');
        return json_encode($results);
    }

    public function prodApplicationCount(Request $request, $partNumber)
    {

        $partNumber = urldecode($partNumber);

        // $count = DB::connection(self::$aces_vcdb)
        //         ->select(DB::raw("SELECT COUNT(*) as row_count FROM (SELECT DISTINCT CAST(a.YearID AS char) as year,TRIM(ma.MakeName) as make,a.MakeID,a.ModelID,GROUP_CONCAT(DISTINCT a.EngineBaseID) as EngineBaseID,TRIM(mo.ModelName) as model,CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'), CONCAT(NULLIF(TRIM(`eb`.`Cylinders`), '-'), 'Cyl'), NULLIF(TRIM(`eb`.`BlockType`), '-'),NULLIF(`ft`.`EngineDisplay`, '-')) AS engine,COUNT(a.id) as numberofrec,min(a.YearID) as minyear,max(a.YearID) as maxyear 
        //             FROM $this->pro.applications a JOIN $this->vcdb.make ma ON a.MakeID = ma.MakeID 
        //             JOIN $this->vcdb.model mo ON a.ModelID = mo.ModelID 
        //             JOIN $this->vcdb.engineconfig ec ON a.EngineConfigID = ec.EngineConfigID 
        //             JOIN $this->vcdb.enginebase eb ON a.EngineBaseID = eb.EngineBaseID 
        //             LEFT JOIN $this->pro.fueltype_web_display_mappings ft ON ec.FuelTypeID = ft.FuelTypeID 
        //             WHERE a.partnumber='$partNumber' 
        //             GROUP BY make,model,engine 
        //             ORDER BY make,model,engine ) as cnt"));
        $count = DB::connection(self::$aces_vcdb)
            ->select("SELECT COUNT(*) as row_count FROM (SELECT DISTINCT CAST(a.YearID AS char) as year,TRIM(ma.MakeName) as make,a.MakeID,a.ModelID,GROUP_CONCAT(DISTINCT a.EngineBaseID) as EngineBaseID,TRIM(mo.ModelName) as model,CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'), CONCAT(NULLIF(TRIM(`eb`.`Cylinders`), '-'), 'Cyl'), NULLIF(TRIM(`eb`.`BlockType`), '-'),NULLIF(`ft`.`EngineDisplay`, '-')) AS engine,COUNT(a.id) as numberofrec,min(a.YearID) as minyear,max(a.YearID) as maxyear 
                    FROM $this->pro.applications a JOIN make ma ON a.MakeID = ma.MakeID 
                    JOIN model mo ON a.ModelID = mo.ModelID 
                    JOIN engineconfig ec ON a.EngineConfigID = ec.EngineConfigID 
                    JOIN enginebase eb ON a.EngineBaseID = eb.EngineBaseID 
                    LEFT JOIN $this->pro.fueltype_web_display_mappings ft ON ec.FuelTypeID = ft.FuelTypeID 
                    JOIN $this->pro.partNumberInfo p ON a.part_id=p.part_id
                    WHERE p.partNumber=:partNumber 
                    GROUP BY make,model,engine 
                    ORDER BY make,model,engine ) as cnt", ['partNumber' => $partNumber]);

        // return $this->sendResponse($count, 'success');
        return json_encode($count);
    }

    public function statisticsApplCrossRef(Request $request, $search_name, $label)
    {
        if ($search_name != '' && $label != '') {
            if ($search_name == 'application') {
                $colName = 'applications_statistics_app';
            } else {
                $colName = 'crossref_statistics_app';
            }

            $curentMonth = date('m');
            $curentYear = date('Y');

            $cnt = DB::connection(self::$main_db)->select("SELECT id FROM $colName where app_month=:month and app_year=:year and label=:label", ['month' => $curentMonth, 'year' => $curentYear, 'label' => $label]);

            if (empty($cnt[0])) {
                DB::connection(self::$main_db)->insert("INSERT INTO $colName (app_month,app_year,label,label_count) VALUES (:month,:year,:label,'1')", ['month' => $curentMonth, 'year' => $curentYear, 'label' => $label]);
            } else {
                $appId = $cnt[0]->id;
                DB::connection(self::$main_db)->update("UPDATE $colName SET label_count=label_count+1 WHERE id=:id", ['id' => $appId]);
            }
            $wpdb = [];

            return $this->sendResponse($wpdb, 'success');
        }
    }

    public function prodApplicationNew(Request $request, $partNumber)
    {

        $partNumber = urldecode($partNumber);

        $product = DB::connection(self::$aces_vcdb)
            // ->select(DB::raw("SELECT STRAIGHT_JOIN a.YearID AS year,TRIM(ma.MakeName) AS make,TRIM(mo.ModelName) AS model,CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'), CONCAT(NULLIF(TRIM(`eb`.`Cylinders`), '-'), 'Cyl'), NULLIF(TRIM(`eb`.`BlockType`), '-'),NULLIF(`ft`.`EngineDisplay`, '-')) AS engine
            // FROM $this->pro.applications a JOIN make ma ON a.MakeID = ma.MakeID 
            // JOIN model mo ON a.ModelID = mo.ModelID 
            // JOIN engineconfig ec ON a.EngineConfigID = ec.EngineConfigID 
            // JOIN enginebase eb ON a.EngineBaseID = eb.EngineBaseID 
            // LEFT JOIN $this->pro.fueltype_web_display_mappings ft ON ec.FuelTypeID = ft.FuelTypeID 
            // WHERE a.partnumber='$partNumber' 
            // GROUP BY year,make,model,engine  
            // ORDER BY make,model,engine,year"));
            ->select("SELECT a.YearID AS year,TRIM(ma.MakeName) AS make,TRIM(mo.ModelName) AS model,CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'), CONCAT(NULLIF(TRIM(`eb`.`Cylinders`), '-'), 'Cyl'), NULLIF(TRIM(`eb`.`BlockType`), '-'),NULLIF(`ft`.`EngineDisplay`, '-')) AS engine
                    FROM $this->pro.applications a JOIN make ma ON a.MakeID = ma.MakeID 
                    JOIN model mo ON a.ModelID = mo.ModelID 
                    JOIN engineconfig ec ON a.EngineConfigID = ec.EngineConfigID 
                    JOIN enginebase eb ON a.EngineBaseID = eb.EngineBaseID 
                    LEFT JOIN $this->pro.fueltype_web_display_mappings ft ON ec.FuelTypeID = ft.FuelTypeID 
                    JOIN $this->pro.partNumberInfo p ON a.part_id=p.part_id
                    WHERE p.partNumber=:partNumber 
                    GROUP BY year,make,model,engine  
                    ORDER BY make,model,engine,year", ['partNumber' => $partNumber]);



        $products_final = [];

        if (!empty($product)) {

            $year_range = [];
            $final_ymme = [];




            foreach ($product as $keys => $value) {


                $reuse_code = false;

                $current_year = $value->year;
                $current_mme = $value->make . " " . $value->model . " " . $value->engine;

                if (isset($product[$keys + 1])) {

                    $next_row = $product[$keys + 1];
                    $next_mme = $next_row->make . " " . $next_row->model . " " . $next_row->engine;

                    if ($current_mme == $next_mme) {

                        $next_year = $next_row->year;
                        if (($current_year + 1) == $next_year) {
                            array_push($year_range, $current_year);
                        } else {
                            $reuse_code = true;
                        }
                    } else {
                        $reuse_code = true;
                    }
                } else {
                    $reuse_code = true;
                }


                //if mme is different,last element of array,if ymm same but range years not incremented by 1
                if ($reuse_code == true) {

                    if (count($year_range) > 0) {

                        array_push($year_range, $current_year);

                        $min = min($year_range);
                        $max = max($year_range);
                        $min_max = $min . "-" . $max;


                        $value->year = $min_max;

                        $year_range = [];

                    } else {
                        $value->year = $current_year;
                    }

                    array_push($products_final, $value);
                }

            }

        }


        $results["applications"] = $products_final;
        return $this->sendResponse($results, 'success');
    }

    function group_nums($array)
    {
        $ret = array();
        $temp = array();
        foreach ($array as $val) {
            if (next($array) == ($val + 1))
                $temp[] = $val;
            else
                if (count($temp) > 0) {
                    $temp[] = $val;
                    $ret[] = $temp[0] . ':' . end($temp);
                    $temp = array();
                } else
                    $ret[] = $val;
        }
        return $ret;
    }

    //Product page
    public function productpage(Request $request, $partNumber)
    {

        $partNumber = urldecode($partNumber);

        $product_specs = DB::connection(self::$main_db)
            // ->select(DB::raw("SELECT ms.PAName,mp.value,ms.PAID FROM part_attributes_mapper mp 
            // LEFT JOIN part_attributes_master ms ON ms.PAID=mp.PAID WHERE partNumber='$partNumber' 
            // GROUP BY ms.PAName ORDER BY FIELD(ms.PAName,'Shape','Gasket Material','Anti-Drain Back Valve','Thread Size','Bypass Relief Valve','Burst Pressure','Micron Rating','Gasket Thickness','Gasket Outside Diameter','Gasket Inside Diameter','Outside Diameter','Height','Width','Length','Side C Length','Side B Length','Side A Length')DESC"));
            ->select("SELECT ms.PAName,mp.value,ms.PAID FROM part_attributes_mapper mp 
                    LEFT JOIN part_attributes_master ms ON ms.PAID=mp.PAID
                    JOIN partNumberInfo p ON mp.part_id=p.part_id
                    WHERE p.partNumber=:partNumber 
                    GROUP BY ms.PAID ORDER BY FIELD(ms.PAName,'Shape','Gasket Material','Anti-Drain Back Valve','Thread Size','Bypass Relief Valve','Burst Pressure','Micron Rating','Gasket Thickness','Gasket Outside Diameter','Gasket Inside Diameter','Outside Diameter','Height','Width','Length','Side C Length','Side B Length','Side A Length') DESC", ['partNumber' => $partNumber]);


        $PAID = array(14, 19, 24, 25, 31, 522, 531, 534, 568, 569, 570, 576, 577, 578, 579, 1908, 1172, 9001, 9035, 9036);
        $attributes_array = array();
        $flag_height = 0;

        if (!empty($product_specs)) {
            foreach ($product_specs as $product_specs1) {

                if ($product_specs1->PAID == 19 && $flag_height == 1) {
                    continue;
                }

                $spec_value1 = '';
                $spec_value1 = strtoupper($product_specs1->value);

                //e.g 6.31 IN , 6.31IN
                if (preg_match('/^(\d+\.?\d*)IN$/', $spec_value1) == true || preg_match('/^(\d+\.?\d*) IN$/', $spec_value1) == true) {
                    $spec_value = str_replace('IN', '', $spec_value1);

                } else {
                    $spec_value = $product_specs1->value;
                }



                if (in_array($product_specs1->PAID, $PAID) && strpos($spec_value1, '/min') === false) {
                    $reg_line = false;
                    $reg_line = preg_match('/[|,±?\/]/', $spec_value); // check if | , / present in string
                    if (strpos($spec_value1, 'MM') == true && strpos($spec_value1, 'IN') == false) {

                        if (!$reg_line) {
                            $split_value_MM = explode("MM", $product_specs1->value);
                            $spec_value = trim($split_value_MM[0]);

                            if (is_numeric($spec_value)) {
                                $spec_value = $spec_value / 25.4; //convert mm value to inch
                            }
                        } elseif ($reg_line) {


                            $components = preg_split('/[|,±?\/]/', $spec_value);

                            if (count($components) > 0 && $components[0] != $spec_value) {
                                if (strpos($spec_value1, '±') !== false) {
                                    $spec_value = $components[0];
                                    if (is_numeric($spec_value)) {
                                        $spec_value = $spec_value / 25.4;
                                        $spec_value = round($spec_value, 2);
                                    } else {
                                        $spec_value = round($components[0], 2);
                                    }
                                } else {
                                    $spec_value = round($components[0], 2);
                                }

                            }
                        }
                    } elseif (strpos($spec_value1, 'IN') !== false) {
                        $spec_value = str_replace('IN', '', $spec_value1);
                        if ($reg_line) {

                            $components = preg_split('/[|,±?\/]/', $spec_value);

                            if (count($components) > 0 && $components[0] != $spec_value) {
                                $spec_value = round($components[0], 2);
                            }
                        }
                    } else {
                        if ($reg_line) {

                            $components = preg_split('/[|,±?\/]/', $spec_value);

                            if (count($components) > 0 && $components[0] != $spec_value) {
                                $spec_value = round($components[0], 2);
                            }
                        }
                    }

                }

                $split_value_PAID = "";
                if ($product_specs1->PAID == 627 || $product_specs1->PAID == -627) {
                    if (strpos($spec_value, 'KG') !== false) {
                        $split_value_PAID = explode(" KG", $spec_value);
                        $split_value_PAID[0] = round($split_value_PAID[0], 2);
                        $spec_value = $split_value_PAID[0] * 2.205;
                        $spec_value = round($spec_value, 2);
                        $spec_value = $spec_value . " LBS";
                    } elseif (strpos($spec_value, 'PG') !== false) {
                        $split_value_PAID = explode("PG", $spec_value);
                        $split_value_PAID[0] = round($split_value_PAID[0], 2);
                        $spec_value = $split_value_PAID[0] * 2.20462E-15;
                        $spec_value = $spec_value * 1E15;
                        $spec_value = round($spec_value, 2);
                        $spec_value = $spec_value . " LBS";
                    } else {
                        $spec_value = $spec_value;
                    }
                }

                //name
                if ($product_specs1->PAID == 31) {
                    $flag_height = 1;
                }
                $product_specs1->product_specs_name = $product_specs1->PAName;

                //value

                if (in_array($product_specs1->PAID, $PAID) && strpos($spec_value1, '/min') === false) {

                    //if '±' not present in the string and no two '.' present in string
                    $reg_exp = preg_match('/[a-zA-Z\"\'\/^±£$%&*()}{@#~?><>,|=_+¬-]/', $spec_value);
                    if (!$reg_exp && substr_count($spec_value, '.') < 2) {
                        $product_specs1->product_specs_value = round($spec_value, 2);
                    } else {
                        $product_specs1->product_specs_value = ucwords(trim($spec_value));
                    }
                } else {
                    $product_specs1->product_specs_value = ucwords(trim($spec_value));
                }
            }
        }

        $results["product_specs"] = $product_specs;

        // $results["partinterchangeInfo"] = PartInterchangeMapper::select("partInterchange_mapper.partIntPartNumber","ib.interchange_name")
        //             ->join('Interchangename_brandcode_mapper as ib', 'partInterchange_mapper.InterchangeNotes', '=', 'ib.id')
        //             ->where('partInterchange_mapper.partNumber', $partNumber)
        //             ->orderBy('ib.interchange_name', 'ASC')
        //             ->get();
        // $results["partinterchangeInfo"] = PartInterchangeMapper::select("partInterchange_mapper.partIntPartNumber", "ib.BrandName as interchange_name")
        //     ->join('Interchangename_brandcode_mapper as ib', function ($join) {
        //         $join->on('partInterchange_mapper.partIntBrandID', '=', 'ib.BrandID')
        //             ->on('partInterchange_mapper.partIntSubBrandID', '<=>', 'ib.SubBrandID');
        //     })
        //     ->join('partNumberInfo as pni', 'partInterchange_mapper.part_id', '=', 'pni.part_id')
        //     ->where('pni.partNumber', $partNumber)
        //     ->orderBy('ib.BrandName', 'ASC')
        //     ->get();

        $imageInfo = DB::connection(self::$main_db)
            // ->select(DB::raw("SELECT img_id,partNumber,fileName,flag from image_mapper WHERE partNumber='$partNumber'
            //     ORDER BY CASE 
            //     WHEN fileName LIKE '%ZZ2_FRO.%' then 1 WHEN fileName LIKE '%P02_.%' then 2
            //     WHEN fileName LIKE '%P04_FRO.%' then 3 WHEN fileName LIKE '%P01_BAC.%' then 4
            //     WHEN fileName LIKE '%P01_TOP.%' then 5 WHEN fileName LIKE '%P01_BOT.%' then 6
            //     WHEN fileName LIKE '%P01_SID.%' then 7 WHEN fileName LIKE '%P01_LEF.%' then 8
            //     WHEN fileName LIKE '%P01_RIG.%' then 9 WHEN fileName LIKE '%P01_ANG.%' then 10
            //     WHEN fileName LIKE '%-F.%' then 11 WHEN fileName LIKE '%-E.%' then 12
            //     WHEN fileName LIKE '%-A.%' then 13 WHEN fileName LIKE '%-B.%' then 14
            //     WHEN fileName LIKE '%-C.%' then 15 WHEN fileName LIKE '%-D.%' then 16
            //     WHEN fileName LIKE '%-G.%' then 17 WHEN fileName LIKE '%-H.%' then 18
            //     WHEN fileName LIKE '%-K.%' then 19 WHEN fileName LIKE '%-I.%' then 20
            //     ELSE 21 END"));
            ->select("SELECT img_id,p.partNumber,im.fileName from image_mapper im
                    JOIN partNumberInfo p ON im.part_id=p.part_id
                    WHERE p.partNumber=:partNumber
                    GROUP BY im.fileName
                    ORDER BY CASE 
                    WHEN fileName LIKE '%ZZ2_FRO.%' then 1 WHEN fileName LIKE '%P02_.%' then 2
                    WHEN fileName LIKE '%P04_FRO.%' then 3 WHEN fileName LIKE '%P01_BAC.%' then 4
                    WHEN fileName LIKE '%P01_TOP.%' then 5 WHEN fileName LIKE '%P01_BOT.%' then 6
                    WHEN fileName LIKE '%P01_SID.%' then 7 WHEN fileName LIKE '%P01_LEF.%' then 8
                    WHEN fileName LIKE '%P01_RIG.%' then 9 WHEN fileName LIKE '%P01_ANG.%' then 10
                    WHEN fileName LIKE '%-F.%' then 11 WHEN fileName LIKE '%-E.%' then 12
                    WHEN fileName LIKE '%-A.%' then 13 WHEN fileName LIKE '%-B.%' then 14
                    WHEN fileName LIKE '%-C.%' then 15 WHEN fileName LIKE '%-D.%' then 16
                    WHEN fileName LIKE '%-G.%' then 17 WHEN fileName LIKE '%-H.%' then 18
                    WHEN fileName LIKE '%-K.%' then 19 WHEN fileName LIKE '%-I.%' then 20
                    ELSE 21 END", ['partNumber' => $partNumber]);


        // if(!empty($imageInfo)) {

        //     $image_count=0;

        //     foreach ($imageInfo as $key=>$imageInfo1) {

        //         $remoteFileUrl = $this->image_path.$imageInfo1->fileName;

        //         $options = [
        //             'http' => [
        //                 'method' => 'HEAD',
        //                 'ignore_errors' => true,
        //             ],
        //         ];
        //         $context = stream_context_create($options);

        //         $response = file_get_contents($remoteFileUrl, false, $context);

        //         if ($response !== false) {
        //             // Check the response status code
        //             $headers = $http_response_header; // This variable contains the response headers
        //             $statusCode = explode(' ', $headers[0])[1];
        //             if ($statusCode === '200') {
        //                 $image_count++;
        //             } else {
        //                 unset($imageInfo[$key]);                    
        //             }
        //         } else {
        //             unset($imageInfo[$key]);
        //         }

        //     }

        // }

        $results["imageInfo"] = array_values($imageInfo);

        // $results["package"]=DB::connection(self::$main_db)
        //         ->select(DB::raw("SELECT height,width,length,weight FROM package WHERE partNumber='$partNumber'"));
        $results["package"] = DB::connection(self::$main_db)
            ->select("SELECT height,width,length,weight 
            FROM package
            JOIN partNumberInfo pni ON package.part_id = pni.part_id
            WHERE pni.partNumber=:partNumber GROUP BY pni.partNumber", ['partNumber' => $partNumber]);

        return $this->sendResponse($results, 'success');
    }

    public function productListBase(Request $request, $baseVehicleId, $engineId, $qualifier_id, $qualifier_name)
    {
        $store_upcoming = [];
        $store_upcoming_name = [];
        $store_upcoming1 = [];
        $where_clause = [];
        $prevqualifier = [];
        $qualifierlist = "";
        $qualifierspe = "";
        $qualBindings = [];

        $store_upcoming = array_unique(explode(",", $qualifier_id));
        $store_upcoming_name = array_unique(explode(",", urldecode($qualifier_name)));

        if ($store_upcoming_name[0] == "noqualifier") {
            $store_upcoming_name = [];
        }


        if ($store_upcoming[0] != "noqualifier") {
            if (count($store_upcoming) > 1) {
                $qualifierspe .= ",CONCAT_WS(',',";
                foreach ($store_upcoming as $value) {
                    $qual = explode(":", $value);
                    $qual[0] = $this->safeColumn($qual[0]);
                    $qualKey = 'q' . count($qualBindings);
                    $qualBindings[$qualKey] = $qual[1];
                    $where_clause[] = " and (a." . $qual[0] . "=:" . $qualKey . " OR a." . $qual[0] . " IS NULL)";
                    $prevqualifier[] = "GROUP_CONCAT(CONCAT('" . $qual[0] . ":', IFNULL(a." . $qual[0] . ",'')))";
                }
                $qualifierspe .= implode(",", $prevqualifier);
                $qualifierspe .= ") as f";
                $qualifierlist = implode($where_clause);
            } else {
                $qual = explode(":", $store_upcoming[0]);
                $qual[0] = $this->safeColumn($qual[0]);
                $qualBindings['q0'] = $qual[1];
                $qualifierlist = " and (a." . $qual[0] . "=:q0 OR a." . $qual[0] . " IS NULL)";
                $qualifierspe = ",CONCAT_WS(',',";
                $qualifierspe .= "GROUP_CONCAT(CONCAT('" . $qual[0] . ":', IFNULL(a." . $qual[0] . ",'')))";
                $qualifierspe .= ") as f";
                $prevqualifier[] = $qual[0];
            }
        }

        $bindings = ['baseVehicleId' => $baseVehicleId];
        $engineIn = $this->bindList('engine', $engineId, $bindings);
        $bindings += $qualBindings;

        $results["partTypeArray"] = DB::connection(self::$main_db)
            // ->select(DB::raw("SELECT distinct(p.partNumber),CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
            // IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
            // IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
            // IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
            // IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
            // IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
            // IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
            // IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
            // IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
            // IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
            // IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
            // IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
            // IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
            // IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
            // IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
            // IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
            // IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
            // IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
            // IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
            // IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
            // IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
            // IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
            // IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
            // IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
            // IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
            // IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
            // IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
            // IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
            // IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
            // IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
            // IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
            // IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
            // IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
            // IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
            // IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
            // IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
            // IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
            // IFNULL(a.WheelBaseID,'')))) as q,p.partType,pm.partTypename,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
            // FROM partNumberInfo p left join applications a on p.partNumber=a.partnumber 
            // join parttype_master pm on p.partType=pm.partTypeid 
            // WHERE a.BaseVehicleID=$baseVehicleId and a.EngineBaseID IN($engineId)".$qualifierlist." and pm.partCategoryid='1' 
            // group by p.partNumber order by FIELD(partTypeid,1,12,2,3,16,4,5) ASC,q DESC"));
            ->select("SELECT distinct(p.partNumber),CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                    IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                    IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                    IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                    IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                    IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                    IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                    IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                    IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                    IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                    IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                    IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                    IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                    IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                    IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                    IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                    IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                    IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                    IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                    IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                    IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                    IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                    IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                    IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                    IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                    IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                    IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                    IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                    IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                    IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                    IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                    IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                    IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                    IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                    IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                    IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                    IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                    IFNULL(a.WheelBaseID,'')))) as q,p.PartTerminologyID as partType,pm.partTypename,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
                    FROM partNumberInfo p left join applications a on p.part_id=a.part_id 
                    join parttype_master pm on p.PartTerminologyID=pm.PartTerminologyID 
                    WHERE a.BaseVehicleID=:baseVehicleId and a.EngineBaseID IN($engineIn)" . $qualifierlist . " and pm.partCategoryid='1' 
                    group by p.partNumber order by pm.partTypeOrder ASC,q DESC", $bindings);


        $results["CapsAndPlugsArray"] = DB::connection(self::$main_db)
            // ->select(DB::raw("SELECT p.partNumber,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
            // IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
            // IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
            // IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
            // IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
            // IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
            // IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
            // IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
            // IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
            // IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
            // IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
            // IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
            // IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
            // IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
            // IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
            // IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
            // IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
            // IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
            // IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
            // IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
            // IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
            // IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
            // IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
            // IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
            // IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
            // IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
            // IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
            // IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
            // IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
            // IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
            // IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
            // IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
            // IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
            // IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
            // IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
            // IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
            // IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
            // IFNULL(a.WheelBaseID,'')))) as q,p.partType,pm.partTypename,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
            // FROM partNumberInfo p left join applications a on p.partNumber=a.partnumber 
            // join parttype_master pm on p.partType=pm.partTypeid 
            // WHERE a.BaseVehicleID=$baseVehicleId and a.EngineBaseID IN($engineId)".$qualifierlist." and pm.partCategoryid='2' 
            // group by p.partNumber"));
            ->select("SELECT p.partNumber,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                    IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                    IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                    IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                    IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                    IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                    IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                    IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                    IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                    IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                    IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                    IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                    IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                    IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                    IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                    IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                    IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                    IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                    IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                    IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                    IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                    IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                    IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                    IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                    IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                    IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                    IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                    IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                    IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                    IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                    IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                    IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                    IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                    IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                    IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                    IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                    IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                    IFNULL(a.WheelBaseID,'')))) as q,p.PartTerminologyID as partType,pm.partTypename,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
                    FROM partNumberInfo p left join applications a on p.part_id=a.part_id 
                    join parttype_master pm on p.PartTerminologyID=pm.PartTerminologyID 
                    WHERE a.BaseVehicleID=:baseVehicleId and a.EngineBaseID IN($engineIn)" . $qualifierlist . " and pm.partCategoryid='2' 
                    group by p.partNumber", $bindings);

        $results["WiperBlades"] = DB::connection(self::$main_db)
            // ->select(DB::raw("SELECT DISTINCT a.partType,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
            // IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
            // IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
            // IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
            // IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
            // IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
            // IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
            // IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
            // IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
            // IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
            // IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
            // IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
            // IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
            // IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
            // IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
            // IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
            // IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
            // IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
            // IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
            // IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
            // IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
            // IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
            // IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
            // IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
            // IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
            // IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
            // IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
            // IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
            // IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
            // IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
            // IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
            // IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
            // IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
            // IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
            // IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
            // IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
            // IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
            // IFNULL(a.WheelBaseID,'')))) as q,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,p.partNumber,pm.partTypename,a.partSubtype,a.BaseVehicleID,a.EngineBaseID,psm.partSubtypename $qualifierspe 
            // FROM applications a join partNumberInfo p on a.partnumber=p.partNumber 
            // join parttype_master pm on a.partType=pm.partTypeid join partsubtype_master psm on a.partSubtype=psm.partSubtypeid 
            // WHERE a.BaseVehicleID=$baseVehicleId and a.EngineBaseID IN($engineId)".$qualifierlist." and a.partSubtype IN(1,2,3,4) and pm.partCategoryid='3' 
            // GROUP by p.partNumber,pm.partTypename ORDER BY a.partSubtype,FIELD(pm.partTypename,'Rear Blade','Passenger Side','Driver Side')DESC"));
            ->select("SELECT DISTINCT p.PartTerminologyID as partType,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                    IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                    IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                    IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                    IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                    IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                    IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                    IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                    IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                    IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                    IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                    IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                    IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                    IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                    IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                    IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                    IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                    IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                    IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                    IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                    IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                    IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                    IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                    IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                    IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                    IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                    IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                    IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                    IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                    IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                    IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                    IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                    IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                    IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                    IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                    IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                    IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                    IFNULL(a.WheelBaseID,'')))) as q,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,p.partNumber,pm.partTypename,a.BaseVehicleID,a.EngineBaseID,ps.Position as partTypename $qualifierspe 
                    FROM applications a 
                    JOIN positions ps ON a.PositionID = ps.PositionID
                    join partNumberInfo p on a.part_id=p.part_id 
                    join parttype_master pm on p.PartTerminologyID=pm.PartTerminologyID 
                    WHERE a.BaseVehicleID=:baseVehicleId and a.EngineBaseID IN($engineIn)" . $qualifierlist . " and pm.partCategoryid='3' 
                    GROUP by p.partNumber, ps.PositionID
                    ORDER BY FIELD(ps.PositionID,30,104,22,103)DESC", $bindings);


        $fueltyeparray = DB::connection(self::$aces_vcdb)->select("SELECT FuelTypeName FROM `fueltype`");
        $store_fueltyename = [];

        foreach ($fueltyeparray as $fueltyeparray1) {
            array_push($store_fueltyename, $fueltyeparray1->FuelTypeName);
        }

        $get_engine_name = [];
        for ($i = 0; $i < count($store_upcoming_name); $i++) {
            $trimmed_value_q = trim($store_upcoming_name[$i]);
            if (in_array($trimmed_value_q, $store_fueltyename)) {
                array_push($get_engine_name, $trimmed_value_q);
            }
        }

        if (count($get_engine_name) > 0) {
            $fluidBindings = $bindings;
            $query_parts = array();
            foreach (array_values($get_engine_name) as $i => $ge) {
                $fluidBindings['fuel' . $i] = '%' . $ge . '%';
                $query_parts[] = 'a.engine LIKE :fuel' . $i;
            }
            $string = implode(' OR ', $query_parts);

            $results["Fluids"] = DB::connection(self::$main_db)
                ->select("SELECT DISTINCT a.partnumber,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                    IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                    IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                    IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                    IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                    IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                    IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                    IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                    IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                    IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                    IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                    IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                    IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                    IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                    IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                    IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                    IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                    IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                    IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                    IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                    IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                    IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                    IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                    IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                    IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                    IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                    IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                    IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                    IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                    IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                    IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                    IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                    IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                    IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                    IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                    IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                    IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                    IFNULL(a.WheelBaseID,'')))) as q,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,fm.partTypename,a.partTypeid,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
                    FROM `applications3` a JOIN `fluids_parttype_master` fm ON a.partTypeid=fm.partTypeid 
                    WHERE a.BaseVehicleID=:baseVehicleId and a.EngineBaseID IN($engineIn)" . $qualifierlist . " AND ($string) 
                    GROUP BY a.partnumber,fm.partTypename ORDER BY fm.partTypename", $fluidBindings);
        } else {
            $results["Fluids"] = DB::connection(self::$main_db)
                ->select("SELECT DISTINCT a.partnumber,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                    IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                    IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                    IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                    IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                    IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                    IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                    IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                    IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                    IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                    IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                    IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                    IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                    IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                    IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                    IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                    IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                    IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                    IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                    IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                    IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                    IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                    IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                    IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                    IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                    IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                    IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                    IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                    IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                    IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                    IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                    IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                    IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                    IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                    IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                    IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                    IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                    IFNULL(a.WheelBaseID,'')))) as q,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,fm.partTypename,a.partTypeid,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
                    FROM `applications3` a JOIN `fluids_parttype_master` fm ON a.partTypeid=fm.partTypeid 
                    WHERE a.BaseVehicleID=:baseVehicleId and a.EngineBaseID IN($engineIn)" . $qualifierlist . " 
                    GROUP BY a.partnumber,fm.partTypename ORDER BY fm.partTypename", $bindings);
        }

        return $this->sendResponse($results, 'success');
    }

    public function productlist(Request $request, $baseVehicleId, $engineId, $qualifier_id, $qualifier_name)
    {
        $store_upcoming = [];
        $store_upcoming_name = [];
        $where_clause = [];
        $prevqualifier = [];


        $store_upcoming = array_unique(explode(",", $qualifier_id));
        $store_upcoming_name = array_unique(explode(",", urldecode($qualifier_name)));

        if ($store_upcoming_name[0] == "noqualifier") {
            $store_upcoming_name = [];
        }


        $qualifierlist = "";
        $qualifierspe = "";
        $qualBindings = [];
        if ($store_upcoming[0] != "noqualifier") {
            if (count($store_upcoming) > 1) {
                $qualifierspe .= ",CONCAT_WS(',',";
                foreach ($store_upcoming as $value) {
                    $qual = explode(":", $value);
                    $qual[0] = $this->safeColumn($qual[0]);
                    $qualKey = 'q' . count($qualBindings);
                    $qualBindings[$qualKey] = $qual[1];
                    $where_clause[] = " and (a." . $qual[0] . "=:" . $qualKey . " OR a." . $qual[0] . " IS NULL)";
                    $prevqualifier[] = "GROUP_CONCAT(CONCAT('" . $qual[0] . ":', IFNULL(a." . $qual[0] . ",'')))";
                }
                $qualifierspe .= implode(",", $prevqualifier);
                $qualifierspe .= ") as f";
                $qualifierlist = implode($where_clause);
            } else {
                $qual = explode(":", $store_upcoming[0]);
                $qual[0] = $this->safeColumn($qual[0]);
                $qualBindings['q0'] = $qual[1];
                $qualifierlist = " and (a." . $qual[0] . "=:q0 OR a." . $qual[0] . " IS NULL)";
                $qualifierspe = ",CONCAT_WS(',',";
                $qualifierspe .= "GROUP_CONCAT(CONCAT('" . $qual[0] . ":', IFNULL(a." . $qual[0] . ",'')))";
                $qualifierspe .= ") as f";
                $prevqualifier[] = $qual[0];
            }
        }

        $bindings = ['baseVehicleId' => $baseVehicleId];
        $engineIn = $this->bindList('engine', $engineId, $bindings);
        $bindings += $qualBindings;

        $results["partTypeArray"] = DB::connection(self::$main_db)
            // ->select(DB::raw("SELECT distinct(p.partNumber),CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
            // IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
            // IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
            // IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
            // IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
            // IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
            // IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
            // IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
            // IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
            // IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
            // IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
            // IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
            // IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
            // IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
            // IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
            // IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
            // IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
            // IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
            // IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
            // IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
            // IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
            // IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
            // IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
            // IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
            // IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
            // IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
            // IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
            // IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
            // IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
            // IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
            // IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
            // IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
            // IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
            // IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
            // IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
            // IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
            // IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
            // IFNULL(a.WheelBaseID,'')))) as q,p.partType,pm.partTypename,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
            // FROM partNumberInfo p left join applications a on p.partNumber=a.partnumber 
            // join parttype_master pm on p.partType=pm.partTypeid WHERE a.BaseVehicleID=$baseVehicleId 
            // and a.EngineBaseID IN($engineId)".$qualifierlist." and pm.partCategoryid='1' 
            // group by p.partNumber order by FIELD(partTypeid,1,12,2,3,16,4,5) ASC,f DESC"));
            ->select("SELECT distinct(p.partNumber),CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                IFNULL(a.WheelBaseID,'')))) as q,p.PartTerminologyID as partType,pm.partTypename,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
                FROM partNumberInfo p left join applications a on p.part_id=a.part_id 
                join parttype_master pm on p.PartTerminologyID=pm.PartTerminologyID WHERE a.BaseVehicleID=:baseVehicleId 
                and a.EngineBaseID IN($engineIn)" . $qualifierlist . " and pm.partCategoryid='1' 
                group by p.partNumber order by pm.partTypeOrder ASC,q DESC", $bindings);

        $results["CapsAndPlugsArray"] = DB::connection(self::$main_db)
            // ->select(DB::raw("SELECT p.partNumber,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
            // IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
            // IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
            // IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
            // IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
            // IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
            // IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
            // IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
            // IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
            // IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
            // IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
            // IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
            // IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
            // IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
            // IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
            // IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
            // IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
            // IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
            // IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
            // IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
            // IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
            // IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
            // IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
            // IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
            // IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
            // IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
            // IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
            // IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
            // IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
            // IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
            // IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
            // IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
            // IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
            // IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
            // IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
            // IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
            // IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
            // IFNULL(a.WheelBaseID,'')))) as q,p.partType,pm.partTypename,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
            // FROM partNumberInfo p left join applications a on p.partNumber=a.partnumber 
            // join parttype_master pm on p.partType=pm.partTypeid WHERE a.BaseVehicleID=$baseVehicleId 
            // and a.EngineBaseID IN($engineId)".$qualifierlist." and pm.partCategoryid='2' group by p.partNumber"));
            ->select("SELECT p.partNumber,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                IFNULL(a.WheelBaseID,'')))) as q,p.PartTerminologyID as partType,pm.partTypename,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
                FROM partNumberInfo p left join applications a on p.part_id=a.part_id 
                join parttype_master pm on p.PartTerminologyID=pm.PartTerminologyID WHERE a.BaseVehicleID=:baseVehicleId 
                and a.EngineBaseID IN($engineIn)" . $qualifierlist . " and pm.partCategoryid='2' group by p.partNumber", $bindings);

        $results["WiperBlades"] = DB::connection(self::$main_db)
            // ->select(DB::raw("SELECT DISTINCT a.partType,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
            // IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
            // IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
            // IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
            // IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
            // IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
            // IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
            // IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
            // IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
            // IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
            // IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
            // IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
            // IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
            // IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
            // IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
            // IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
            // IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
            // IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
            // IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
            // IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
            // IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
            // IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
            // IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
            // IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
            // IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
            // IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
            // IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
            // IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
            // IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
            // IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
            // IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
            // IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
            // IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
            // IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
            // IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
            // IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
            // IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
            // IFNULL(a.WheelBaseID,'')))) as q,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,p.partNumber,pm.partTypename,a.partSubtype,a.BaseVehicleID,a.EngineBaseID,psm.partSubtypename $qualifierspe 
            // FROM applications a join partNumberInfo p on a.partnumber=p.partNumber 
            // join parttype_master pm on a.partType=pm.partTypeid join partsubtype_master psm on a.partSubtype=psm.partSubtypeid 
            // WHERE a.BaseVehicleID=$baseVehicleId and a.EngineBaseID IN($engineId)".$qualifierlist." 
            // and a.partSubtype IN(1,2,3,4) and pm.partCategoryid='3' GROUP by p.partNumber,pm.partTypename
            // ORDER BY a.partSubtype,FIELD(pm.partTypename,'Rear Blade','Passenger Side','Driver Side')DESC"));
            ->select("SELECT DISTINCT p.PartTerminologyID as partType,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                IFNULL(a.WheelBaseID,'')))) as q,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,p.partNumber,pm.partTypename,a.BaseVehicleID,a.EngineBaseID,ps.Position as partTypename $qualifierspe 
                FROM applications a 
                JOIN positions ps ON a.PositionID = ps.PositionID
                join partNumberInfo p on a.part_id=p.part_id 
                join parttype_master pm on p.PartTerminologyID=pm.PartTerminologyID 
                WHERE a.BaseVehicleID=:baseVehicleId and a.EngineBaseID IN($engineIn)" . $qualifierlist . " 
                and pm.partCategoryid='3' GROUP by p.partNumber, ps.PositionID
                ORDER BY FIELD(ps.PositionID,30,104,22,103)DESC", $bindings);

        $fueltyeparray = DB::connection(self::$aces_vcdb)->select("SELECT FuelTypeName FROM `fueltype`");
        $store_fueltyename = [];

        foreach ($fueltyeparray as $fueltyeparray1) {
            array_push($store_fueltyename, $fueltyeparray1->FuelTypeName);
        }

        $get_engine_name = [];

        for ($i = 0; $i < count($store_upcoming_name); $i++) {
            $trimmed_value_q = trim($store_upcoming_name[$i]);

            if (in_array($trimmed_value_q, $store_fueltyename)) {
                array_push($get_engine_name, $trimmed_value_q);
            }
        }

        if (count($get_engine_name) > 0) {
            $fluidBindings = $bindings;
            $query_parts = array();
            foreach (array_values($get_engine_name) as $i => $ge) {
                $fluidBindings['fuel' . $i] = '%' . $ge . '%';
                $query_parts[] = 'a.engine LIKE :fuel' . $i;
            }
            $string = implode(' OR ', $query_parts);

            $results["Fluids"] = DB::connection(self::$main_db)
                ->select("SELECT DISTINCT a.partnumber,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                    IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                    IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                    IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                    IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                    IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                    IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                    IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                    IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                    IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                    IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                    IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                    IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                    IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                    IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                    IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                    IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                    IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                    IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                    IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                    IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                    IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                    IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                    IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                    IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                    IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                    IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                    IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                    IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                    IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                    IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                    IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                    IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                    IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                    IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                    IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                    IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                    IFNULL(a.WheelBaseID,'')))) as q,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,fm.partTypename,a.partTypeid,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
                    FROM `applications3` a JOIN `fluids_parttype_master` fm ON a.partTypeid=fm.partTypeid 
                    WHERE a.BaseVehicleID=:baseVehicleId and a.EngineBaseID IN($engineIn)" . $qualifierlist . " AND ($string) 
                    GROUP BY a.partnumber,fm.partTypename ORDER BY fm.partTypename", $fluidBindings);
        } else {
            $results["Fluids"] = DB::connection(self::$main_db)
                ->select("SELECT DISTINCT a.partnumber,CONCAT_WS(',',GROUP_CONCAT(CONCAT('FuelTypeID:', 
                    IFNULL(a.FuelTypeID,''))),GROUP_CONCAT(CONCAT('AspirationID:', 
                    IFNULL(a.AspirationID,''))),GROUP_CONCAT(CONCAT('DriveTypeID:', 
                    IFNULL(a.DriveTypeID,''))),GROUP_CONCAT(CONCAT('EngineVINID:', 
                    IFNULL(a.EngineVINID,''))),GROUP_CONCAT(CONCAT('EngineDesignationID:', 
                    IFNULL(a.EngineDesignationID,''))),GROUP_CONCAT(CONCAT('CylinderHeadTypeID:', 
                    IFNULL(a.CylinderHeadTypeID,''))),GROUP_CONCAT(CONCAT('SubModelID:', 
                    IFNULL(a.SubModelID,''))),GROUP_CONCAT(CONCAT('TransmissionControlTypeID:', 
                    IFNULL(a.TransmissionControlTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionNumSpeedsID:', 
                    IFNULL(a.TransmissionNumSpeedsID,''))),GROUP_CONCAT(CONCAT('ValvesPerEngineID:', 
                    IFNULL(a.ValvesPerEngineID,''))),GROUP_CONCAT(CONCAT('FuelDeliveryTypeID:', 
                    IFNULL(a.FuelDeliveryTypeID,''))),GROUP_CONCAT(CONCAT('BedTypeID:', 
                    IFNULL(a.BedTypeID,''))),GROUP_CONCAT(CONCAT('BodyNumDoorsID:', 
                    IFNULL(a.BodyNumDoorsID,''))),GROUP_CONCAT(CONCAT('EngineMfrID:', 
                    IFNULL(a.EngineMfrID,''))),GROUP_CONCAT(CONCAT('FuelDeliverySubTypeID:', 
                    IFNULL(a.FuelDeliverySubTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemControlTypeID:', 
                    IFNULL(a.FuelSystemControlTypeID,''))),GROUP_CONCAT(CONCAT('FuelSystemDesignID:', 
                    IFNULL(a.FuelSystemDesignID,''))),GROUP_CONCAT(CONCAT('SteeringTypeID:', 
                    IFNULL(a.SteeringTypeID,''))),GROUP_CONCAT(CONCAT('TransmissionTypeID:', 
                    IFNULL(a.TransmissionTypeID,''))),GROUP_CONCAT(CONCAT('BedLengthID:', 
                    IFNULL(a.BedLengthID,''))),GROUP_CONCAT(CONCAT('BodyTypeID:', 
                    IFNULL(a.BodyTypeID,''))),GROUP_CONCAT(CONCAT('BrakeABSID:', 
                    IFNULL(a.BrakeABSID,''))),GROUP_CONCAT(CONCAT('BrakeSystemID:', 
                    IFNULL(a.BrakeSystemID,''))),GROUP_CONCAT(CONCAT('EngineVersionID:', 
                    IFNULL(a.EngineVersionID,''))),GROUP_CONCAT(CONCAT('FrontBrakeTypeID:', 
                    IFNULL(a.FrontBrakeTypeID,''))),GROUP_CONCAT(CONCAT('FrontSpringTypeID:', 
                    IFNULL(a.FrontSpringTypeID,''))),GROUP_CONCAT(CONCAT('IgnitionSystemTypeID:', 
                    IFNULL(a.IgnitionSystemTypeID,''))),GROUP_CONCAT(CONCAT('MfrBodyCodeID:', 
                    IFNULL(a.MfrBodyCodeID,''))),GROUP_CONCAT(CONCAT('PowerOutputID:', 
                    IFNULL(a.PowerOutputID,''))),GROUP_CONCAT(CONCAT('RearBrakeTypeID:', 
                    IFNULL(a.RearBrakeTypeID,''))),GROUP_CONCAT(CONCAT('RearSpringTypeID:', 
                    IFNULL(a.RearSpringTypeID,''))),GROUP_CONCAT(CONCAT('RegionID:', 
                    IFNULL(a.RegionID,''))),GROUP_CONCAT(CONCAT('SteeringSystemID:', 
                    IFNULL(a.SteeringSystemID,''))),GROUP_CONCAT(CONCAT('TransElecControlledID:', 
                    IFNULL(a.TransElecControlledID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrID:', 
                    IFNULL(a.TransmissionMfrID,''))),GROUP_CONCAT(CONCAT('TransmissionMfrCodeID:', 
                    IFNULL(a.TransmissionMfrCodeID,''))),GROUP_CONCAT(CONCAT('WheelBaseID:', 
                    IFNULL(a.WheelBaseID,'')))) as q,GROUP_CONCAT(DISTINCT a.note SEPARATOR '; ') as note_merged,a.note,fm.partTypename,a.partTypeid,a.BaseVehicleID,a.EngineBaseID $qualifierspe 
                    FROM `applications3` a JOIN `fluids_parttype_master` fm ON a.partTypeid=fm.partTypeid 
                    WHERE a.BaseVehicleID=:baseVehicleId and a.EngineBaseID IN($engineIn)" . $qualifierlist . " 
                    GROUP BY a.partnumber,fm.partTypename ORDER BY fm.partTypename", $bindings);
        }
        return $this->sendResponse($results, 'success');
    }
}
