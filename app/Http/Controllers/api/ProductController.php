<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Controllers\api\ResponseController as ResponseController;
use App\Models\{Application, PartTypeMaster};
use Illuminate\Support\Facades\{DB, Log};

class ProductController extends ResponseController
{
    public static $aces_vcdb = 'vcdb';
    public static $main_db = 'mysql';
    protected $pro;

    protected $image_path;
    protected $default_path;


    public function __construct() {
        $this->pro = config('global.databases.pro');
        $this->vcdb = config('global.databases.vcdb');
        $this->image_path = config('global.databases.imagepath');
        $this->default_path =  config('global.databases.defaultpath');
    }


    public function getAllYears(Request $request) {

    	$products["years"]  =  Application::on('mysql')
                                ->select(DB::raw('DISTINCT(YearID) as year'))
                                ->orderBy('year','DESC')
                                ->get();

        // $products["parttypes"]  = PartTypeMaster::select(DB::raw("CASE WHEN partTypeid = 1 then 'Oil Filter'  ELSE partTypename END AS partTypename"))
        //                             ->whereIn('partTypeid', [1,2,3,4,5,8])
        //                             ->orderByRaw('FIELD(partTypeid,1,2,3,4,5,8)')
        //                             ->get();
       
        $partTypeNames = [
            "Oil Filter",
            "Air Filter",
            "Cabin Air Filter",
            "Fuel Filter",
            "Transmission Filter",
            "Wiper Blade",
        ];

        $products["parttypes"] = array_map(function($name) {
            return (object)['partTypename' => $name];
        }, $partTypeNames);

        return $this->sendResponse($products, 'success');
    }

    public function allMakeModel(Request $request) {

        $data = $request->all();

        $hiddenMakes    = '';
        $hiddenModels   = '';
        $years_between  = '';
        $products       = [];
        $product_type   = $data['parttype'];
        $fromyear       = $data['fromyear'];
        $toyear         = $data['toyear'];

        $getHiddenMakes     = isset($data['make_selected'])?$data['make_selected']:'';
        $getHiddenModels    = isset($data['model_selected'])?$data['model_selected']:'';
        // $partTypeCodeArray  = array("Oil Filter"=>[1,7,12],"Air Filter"=>[2,13],"Cabin Air Filter"=>[3,16],"Fuel Filter"=>[4],"Transmission Filter"=>[5],"Wiper Blade"=>[8,9,11,15,17]);
        $partTypeCodeArray = array("Oil Filter"=>[5340],"Air Filter"=>[6192],"Cabin Air Filter"=>[6832],"Fuel Filter"=>[6200,6216],"Transmission Filter"=>[8600,10964],"Wiper Blade"=>[8852,11713,47330]);

        if($product_type!='') {
            $yearBindings  = [];
            $makeBindings  = [];
            $modelBindings = [];

            if($getHiddenMakes!='') {
                $hiddenMakes = 'and a.MakeID IN('.$this->bindList('make', $getHiddenMakes, $makeBindings).')';
            }

            if($getHiddenModels!='') {
                $hiddenModels = 'and a.ModelID IN('.$this->bindList('model', $getHiddenModels, $modelBindings).')';
            }

            if($fromyear != '' && $toyear !='') {
                $years_between = 'and (a.YearID BETWEEN :fromyear AND :toyear)';
                $yearBindings  = ['fromyear' => $fromyear, 'toyear' => $toyear];
            }


            $products = [];
            $products['make'] = DB::connection(self::$main_db)
                        // ->select(DB::raw("SELECT DISTINCT ma.MakeID,ma.MakeName FROM applications a 
                        // JOIN partNumberInfo p  ON a.partnumber = p.partNumber  
                        // JOIN $this->vcdb.make ma ON a.MakeID=ma.MakeID 
                        // WHERE p.partType IN (".implode(",",$partTypeCodeArray[$product_type]).") $years_between  
                        // ORDER BY ma.MakeName asc"));
                        ->select("SELECT DISTINCT ma.MakeID,ma.MakeName FROM applications a 
                        JOIN partNumberInfo p  ON a.part_id = p.part_id  
                        JOIN $this->vcdb.make ma ON a.MakeID=ma.MakeID 
                        WHERE p.PartTerminologyID IN (".implode(",",$partTypeCodeArray[$product_type]).") $years_between  
                        ORDER BY ma.MakeName asc", $yearBindings);

            $products["model"] = DB::connection(self::$main_db)
                        // ->select(DB::raw("SELECT DISTINCT m.ModelID,m.ModelName FROM applications a 
                        // JOIN partNumberInfo p  ON a.partnumber = p.partNumber  JOIN $this->vcdb.model m 
                        // ON a.ModelID=m.ModelID  WHERE  p.partType IN (".implode(",",$partTypeCodeArray[$product_type]).") $years_between $hiddenMakes  
                        // ORDER BY m.ModelName asc"));
                        ->select("SELECT DISTINCT m.ModelID,m.ModelName FROM applications a 
                        JOIN partNumberInfo p  ON a.part_id = p.part_id  JOIN $this->vcdb.model m 
                        ON a.ModelID=m.ModelID  WHERE  p.PartTerminologyID IN (".implode(",",$partTypeCodeArray[$product_type]).") $years_between $hiddenMakes  
                        ORDER BY m.ModelName asc", $yearBindings + $makeBindings);

            $products["partnumber"] = DB::connection(self::$main_db)
                        // ->select(DB::raw("select p.partnumber from applications a join  $this->vcdb.make ma ON a.MakeID = ma.MakeID 
                        // join $this->vcdb.model mo ON a.ModelID = mo.ModelID join partNumberInfo p on a.partnumber=p.partNumber 
                        // where p.partType in (".implode(",",$partTypeCodeArray[$product_type]).") $years_between $hiddenMakes $hiddenModels  
                        // and p.partnumber not like 'MG%' and p.partnumber NOT IN('NRC','NSC','NRA','NSA','NRO','NSO','NRF','NSF','NRT','NST','TBA','NR') 
                        // group by a.partnumber order by CAST(digits(a.partnumber) as UNSIGNED) desc"));
                        ->select("SELECT p.partNumber as partnumber from applications a join  $this->vcdb.make ma ON a.MakeID = ma.MakeID 
                        join $this->vcdb.model mo ON a.ModelID = mo.ModelID join partNumberInfo p on a.part_id=p.part_id 
                        where p.PartTerminologyID in (".implode(",",$partTypeCodeArray[$product_type]).") $years_between $hiddenMakes $hiddenModels  
                        and p.partNumber not like 'MG%' and p.partNumber NOT IN('NRC','NSC','NRA','NSA','NRO','NSO','NRF','NSF','NRT','NST','TBA','NR') 
                        group by p.partNumber order by CAST(digits(p.partNumber) as UNSIGNED) desc", $yearBindings + $makeBindings + $modelBindings);
            
            return $products;
        }
    }

    public function allProducts(Request $request) {
       
        $data = $request->all();

        $hidden_makes           = '';
        $hidden_models          = '';
        $hidden_partnumbers     = '';
        $product_type           = $data['parttype'];
        $fromyear               = $data['fromyear'];
        $toyear                 = $data['toyear'];
        $get_hidden_makes       = isset($data['make_selected'])?$data['make_selected']:'';
        $get_hidden_models      = isset($data['model_selected'])?$data['model_selected']:'';
        $get_hidden_partnumbers = isset($data['partnumbers_selected'])?$data['partnumbers_selected']:'';


        $filterBindings = [];

        if($fromyear != '' && $toyear !='') {
            $years_between = 'and (a.YearID BETWEEN :fromyear AND :toyear)';
            $filterBindings['fromyear'] = $fromyear;
            $filterBindings['toyear'] = $toyear;
        } else {
            $years_between = '';
        }

        if($get_hidden_makes!='') {
            $hidden_makes = 'and a.MakeID IN('.$this->bindList('make', $get_hidden_makes, $filterBindings).')';
        }
    
        if($get_hidden_models!='') {
            $hidden_models = 'and a.ModelID IN('.$this->bindList('model', $get_hidden_models, $filterBindings).')';
        }
    
        if($get_hidden_partnumbers!='') {
            $hidden_partnumbers = 'and p.partNumber IN('.$this->bindList('pn', $get_hidden_partnumbers, $filterBindings).')';
        }

        // $partTypeCodeArray  = array("Oil Filter"=>[1,7,12],"Air Filter"=>[2,13],"Cabin Air Filter"=>[3,16],"Fuel Filter"=>[4],"Transmission Filter"=>[5],"Wiper Blade"=>[8,9,11,15,17]);
        $partTypeCodeArray = array("Oil Filter"=>[5340],"Air Filter"=>[6192],"Cabin Air Filter"=>[6832],"Fuel Filter"=>[6200,6216],"Transmission Filter"=>[8600,10964],"Wiper Blade"=>[8852,11713,47330]);
        $partTypesIds       = array("Oil Filter"=>1,"Air Filter"=>2,"Cabin Air Filter"=>3,"Fuel Filter"=>4,"Transmission Filter"=>5,"Wiper Blade"=>6);
        $PAID               = array(14, 19, 24, 25, 31, 522, 531, 534, 568, 569, 570, 576, 577, 578, 579, 1908, 1172, 9001, 9035, 9036);
        $attributes_array   = array();
        $flag_height        = 0;
        $products_result    = [];

        if($product_type!='') {
            //product details
            $products_result = DB::connection(self::$main_db)
                    // ->select(DB::raw("select p.partnumber,a.YearID as year,TRIM(ma.MakeName) AS make,TRIM(mo.ModelName) as model,p.partType 
                    // from applications a join  $this->vcdb.make ma ON a.MakeID = ma.MakeID 
                    // join $this->vcdb.model mo ON a.ModelID = mo.ModelID join partNumberInfo p on a.partnumber=p.partNumber 
                    // where p.partType in (".implode(",",$partTypeCodeArray[$product_type]).") $years_between $hidden_makes $hidden_models $hidden_partnumbers 
                    // and p.partnumber not like 'MG%' and p.partnumber NOT IN('NRC','NSC','NRA','NSA','NRO','NSO','NRF','NSF','NRT','NST','TBA','NR') group by a.partnumber 
                    // order by 
                    // (SELECT count(DISTINCT ms.PAName) as c FROM part_attributes_mapper mp join part_attributes_master ms on mp.PAID=ms.PAID 
                    // WHERE mp.partNumber=p.partnumber GROUP BY mp.partNumber) DESC,CAST(digits(a.partnumber) as UNSIGNED) DESC"));
                    ->select("select p.partNumber as partnumber,a.YearID as year,TRIM(ma.MakeName) AS make,TRIM(mo.ModelName) as model,p.PartTerminologyID as partType 
                    from applications a 
                    join  $this->vcdb.make ma ON a.MakeID = ma.MakeID 
                    join $this->vcdb.model mo ON a.ModelID = mo.ModelID 
                    join partNumberInfo p on a.part_id=p.part_id 
                    where p.PartTerminologyID in (".implode(",",$partTypeCodeArray[$product_type]).") $years_between $hidden_makes $hidden_models $hidden_partnumbers 
                    and p.partNumber not like 'MG%' and p.partNumber NOT IN('NRC','NSC','NRA','NSA','NRO','NSO','NRF','NSF','NRT','NST','TBA','NR') group by p.partNumber 
                    order by 
                    (SELECT count(DISTINCT ms.PAName) as c FROM part_attributes_mapper mp join part_attributes_master ms on mp.PAID=ms.PAID 
                    WHERE mp.part_id=p.part_id GROUP BY p.partNumber) DESC,CAST(digits(p.partNumber) as UNSIGNED) DESC", $filterBindings);
            
            foreach ($products_result as $products_result1) {

                    $ids_part       = $partTypesIds[$product_type];
                    $part           = $products_result1->partnumber;
                    $ptypefordis    = substr($part,0,2);
                    $partT          = strtoupper($ptypefordis);
                    if($partT=="DF"){
                        $products_result1->partTypeName ="Diesel-Fuel-Filter";
                    }else{
                        $partTypeName                   = $product_type;
                        $products_result1->partTypeName = str_replace(' ', '-',$partTypeName);
                    }

                   
                    //image filename query
                    $productImg = DB::connection(self::$main_db)
                        // ->select(DB::raw("SELECT fileName from image_mapper WHERE partNumber='$part' 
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
                        //     ELSE 21 END LIMIT 1"));
                        ->select("SELECT fileName from image_mapper im
                            JOIN partNumberInfo p ON im.part_id=p.part_id
                            WHERE p.partNumber=:part 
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
                            ELSE 21 END LIMIT 1", ['part' => $part]);


                    // if(count($productImg) > 0) {
                    //     $remoteFileUrl = $this->image_path.$productImg[0]->fileName;

                    //     $options = [
                    //         'http' => [
                    //             'method' => 'HEAD',
                    //             'ignore_errors' => true,
                    //         ],
                    //     ];
                    //     $context = stream_context_create($options);

                    //     $response = file_get_contents($remoteFileUrl, false, $context);

                    //     if ($response !== false) {
                        
                    //         $headers = $http_response_header; 
                    //         $statusCode = explode(' ', $headers[0])[1];
                    //         if ($statusCode === '200') {
                        
                    //         } else {
                    //             $productImg = [];
                    //         }
                    //     } else {
                    //         $productImg = [];
                    //     }

                    // }


                    if(count($productImg) > 0) {
                        
                        $products_result1->imagePath = $this->image_path.$productImg[0]->fileName;
                        
                    }
                    else {
                        
                        if($ids_part=="6") {
                            $products_result1->imagePath = $this->default_path.'PgFilterLookupREARWIPER.png';
                        }
                        else {
                            $products_result1->imagePath = $this->default_path.'filterType'.$ids_part.'.png';
                        }
                    }

                    //product specification query
                    $product_specs = DB::connection(self::$main_db)
                                // ->select(DB::raw("SELECT ms.PAName,mp.value,ms.PAID FROM part_attributes_mapper mp 
                                // join part_attributes_master ms on mp.PAID=ms.PAID where partNumber='$part' 
                                // group by ms.PAName 
                                // order by FIELD(ms.PAName,'Shape','Gasket Material','Anti-Drain Back Valve','Thread Size','Bypass Relief Valve','Burst Pressure','Micron Rating','Gasket Thickness','Gasket Outside Diameter','Gasket Inside Diameter','Outside Diameter','Height','Width','Length','Side C Length','Side B Length','Side A Length')DESC"));
                                ->select("SELECT ms.PAName,mp.value,ms.PAID FROM part_attributes_mapper mp 
                                join part_attributes_master ms on mp.PAID=ms.PAID
                                JOIN  partNumberInfo pn ON mp.part_id=pn.part_id
                                where pn.partNumber=:part 
                                group by ms.PAName 
                                order by FIELD(ms.PAName,'Shape','Gasket Material','Anti-Drain Back Valve','Thread Size','Bypass Relief Valve','Burst Pressure','Micron Rating','Gasket Thickness','Gasket Outside Diameter','Gasket Inside Diameter','Outside Diameter','Height','Width','Length','Side C Length','Side B Length','Side A Length')DESC", ['part' => $part]);

                    if(!empty($product_specs)) {

                        foreach ($product_specs as $product_specs1) {

                            if($product_specs1->PAID == 19 && $flag_height==1){
                                continue;
                            }
                                                                                                        
                            $spec_value1 = '';
                            $spec_value1 = strtoupper($product_specs1->value);
            
                            //e.g 6.31 IN , 6.31IN
                            if (preg_match('/^(\d+\.?\d*)IN$/', $spec_value1) == true || preg_match('/^(\d+\.?\d*) IN$/', $spec_value1) == true) {
                                $spec_value = str_replace('IN', '',$spec_value1);
                                
                            }
                            else {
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
                                            if(strpos($spec_value1, '±')!== false) {
                                                $spec_value = $components[0];
                                                if (is_numeric($spec_value)) {
                                                    $spec_value = $spec_value / 25.4;
                                                    $spec_value = round($spec_value, 2);
                                                }
                                                else {
                                                    $spec_value = round($components[0], 2);
                                                }
                                            }
                                            else {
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
                                }
                                else {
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
                            if (in_array($product_specs1->PAID, $PAID) && strpos($spec_value1,'/min')===false) {

                                //if '±' not present in the string and no two '.' present in string
                                $reg_exp = preg_match('/[a-zA-Z\"\'\/^±£$%&*()}{@#~?><>,|=_+¬-]/', $spec_value);
                                if (!$reg_exp && substr_count($spec_value, '.') < 2 ) {
                                    $product_specs1->product_specs_value =  round($spec_value,2);  
                                }
                                else {
                                    $product_specs1->product_specs_value = ucwords(trim($spec_value));
                                }                                            
                            } else {
                                $product_specs1->product_specs_value = ucwords(trim($spec_value));
                            }
                        }
                    }

                    //custom key used
                    $products_result1->spec = $product_specs;
                }

            return json_encode($products_result);
        }
    }
}
