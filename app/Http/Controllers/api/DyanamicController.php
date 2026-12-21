<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{PartNumberInfo};
use App\Http\Controllers\api\ResponseController;
use DB;
use Log;
use SoapClient;
use stdClass;
use Exception;
use GuzzleHttp\Client;

class DyanamicController extends ResponseController
{
    public static $aces_vcdb = 'vcdb';
    public static $main_db = 'mysql';
    protected $sp_db;

    public function __construct() {
        $this->pro = config('global.databases.pro');
        $this->vcdb = config('global.databases.vcdb');
    }

    public function index(Request $request,$searchterm)
    {
        $products       = [];
        $search_length  = strlen($searchterm);
        $partNumberId   = 'partnumber';
        $premiumId      = 'partintnumber';
        $pattern        = '/^[a-zA-Z0-9\-_.*\/\s]+$/';
        // Filter input search term
        if (!preg_match($pattern, $searchterm) || $search_length > 30) {
            echo json_encode($products);
            exit();
        }
        

        // Log::info('dynamic search - '.$searchterm);
        //Partnumbers
    	$partnumber = DB::connection(self::$main_db)->select("SELECT '$partNumberId' as id, p.partNumber as label, CONCAT(pm.partTypename, '===', p.PartTerminologyID) as value FROM partNumberInfo p 
            JOIN parttype_master pm ON pm.PartTerminologyID=p.PartTerminologyID 
            WHERE p.partNumber LIKE :term AND p.partNumber NOT IN('NRC','NSC','NRA','NSA','NRO','NSO','NRF','NSF','NRT','NST','TBA','NR') GROUP BY p.partNumber", ['term' => '%'.$searchterm.'%']);

    	if (!empty($partnumber) && count($partnumber) > 0) {
            // Create object for part numbers title
            $partNumberTitle        = new stdClass();
            $partNumberTitle->id    = 'label';
            $partNumberTitle->label = 'Part Numbers';

            array_push($products, $partNumberTitle);
            $products = array_merge($products, $partnumber);
            unset($partNumberTitle);

            //if search term length is less than equal to 2 , return only this result
            if($search_length <= 3) {
                // return $this->sendResponse($products, 'success');
                return json_encode($products);
            }
           
        }
        unset($partNumberId);
        unset($partnumber);

        //Applications
        
        $searchname_appl = str_replace('-','',$searchterm);
        $appl_bindings = [];
        $appl_conditions = [];
        foreach (explode(' ', $searchname_appl) as $i => $word) {
            $appl_bindings['appl'.$i] = '%'.$word.'%';
            $appl_conditions[] = "REPLACE(dsf.YMME_Concatenated,'-','') LIKE :appl".$i;
        }
        $appl_string = implode(' and ', $appl_conditions);
        
        // $pro  = DB::connection(self::$aces_vcdb)->select(DB::raw("SELECT STRAIGHT_JOIN CONCAT(bv.YearID, '!', bv.MakeID, '!', bv.ModelID, '!', GROUP_CONCAT(DISTINCT eb.EngineBaseID)) as id, CONCAT(CAST(bv.YearID AS char), ' ', TRIM(ma.MakeName), ' ', TRIM(mo.ModelName), ' ', CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))) as label, CONCAT(ids.BaseVehicleID, '===', CAST(bv.YearID AS char), '!', TRIM(ma.MakeName), '!', TRIM(mo.ModelName), '!', CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))) as value 
        //             FROM pgi_web_dynamic_search_flat dsf JOIN pgi_web_dynamic_search_flat_ids ids ON dsf.YMME_ID=ids.YMME_Target_ID 
        //             JOIN basevehicle bv ON ids.BaseVehicleID=bv.BaseVehicleID 
        //             JOIN make ma ON bv.MakeID = ma.MakeID 
        //             JOIN model mo ON bv.ModelID = mo.ModelID 
        //             JOIN engineconfig ec ON ids.EngineConfigID = ec.EngineConfigID 
        //             JOIN enginebase eb ON ec.EngineBaseID = eb.EngineBaseID 
        //             LEFT JOIN $this->pro.fueltype_web_display_mappings ft ON ec.FuelTypeID = ft.FuelTypeID 
        //             WHERE REPLACE(dsf.YMME_Concatenated,'-','') LIKE '%$appl_string%' 
        //             GROUP BY CAST(bv.YearID AS char),TRIM(ma.MakeName),TRIM(mo.ModelName),CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L')) 
        //             ORDER BY CAST(bv.YearID AS char) DESC"));
        $pro  = DB::connection(self::$aces_vcdb)->select("SELECT STRAIGHT_JOIN CONCAT(bv.YearID, '!', bv.MakeID, '!', bv.ModelID, '!', GROUP_CONCAT(DISTINCT eb.EngineBaseID)) as id, CONCAT(CAST(bv.YearID AS char), ' ', TRIM(ma.MakeName), ' ', TRIM(mo.ModelName), ' ', CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))) as label, CONCAT(dsf.BaseVehicleID, '===', CAST(bv.YearID AS char), '!', TRIM(ma.MakeName), '!', TRIM(mo.ModelName), '!', CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))) as value 
                    FROM $this->pro.pgi_web_dynamic_search_flat dsf
                    JOIN basevehicle bv ON dsf.BaseVehicleID=bv.BaseVehicleID 
                    JOIN make ma ON bv.MakeID = ma.MakeID 
                    JOIN model mo ON bv.ModelID = mo.ModelID 
                    JOIN engineconfig ec ON dsf.EngineConfigID = ec.EngineConfigID 
                    JOIN enginebase eb ON ec.EngineBaseID = eb.EngineBaseID 
                    LEFT JOIN $this->pro.fueltype_web_display_mappings ft ON ec.FuelTypeID = ft.FuelTypeID 
                    WHERE $appl_string 
                    GROUP BY CAST(bv.YearID AS char),TRIM(ma.MakeName),TRIM(mo.ModelName),CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L')) 
                    ORDER BY CAST(bv.YearID AS char) DESC", $appl_bindings);

        if (!empty($pro)&& count($pro) > 0) {
            // Create object for applications title
            $appTitle        = new stdClass();
            $appTitle->id    = 'label';
            $appTitle->label = 'Applications';

            array_push($products, $appTitle);
            $products = array_merge($products, $pro);
            unset($appTitle);

            //if search term length is less than equal to 2 , return only this result
            if($search_length <= 3) {
                // return $this->sendResponse($products, 'success');
                return json_encode($products);
            }
        }
        unset($pro);
        //Partinterchanges
        $searchterm = str_replace(['-', ' ', '/'], '', $searchterm);
        $premium    = DB::connection(self::$main_db)
                        // ->select(DB::raw("SELECT pm.partIntPartNumber,i.interchange_name,i.id,pm.partNumber 
                        //     FROM partInterchange_mapper pm 
                        //     JOIN Interchangename_brandcode_mapper i ON pm.InterchangeNotes=i.id 
                        //     WHERE pm.partNumber NOT IN('NRC','NSC','NRA','NSA','NRO','NSO','NRF','NSF','NRT','NST','TBA','NR') AND 
                        //     REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(pm.partIntPartNumber,'-',''),'*',''),' ',''),'_',''),'/','') LIKE '%$searchterm%' 
                        //     GROUP BY pm.partIntPartNumber,i.interchange_name"));
                        ->select("SELECT '$premiumId' as id, CONCAT(pm.partIntPartNumber, ' ', i.BrandName) as label, CONCAT(pm.partIntPartNumber, '===', i.id) as value 
                            FROM partInterchange_mapper pm 
                            JOIN Interchangename_brandcode_mapper i ON pm.partIntBrandID=i.BrandID AND pm.partIntSubBrandID <=> i.SubBrandID
                            JOIN partNumberInfo p ON pm.part_id=p.part_id
                            WHERE p.partNumber NOT IN('NRC','NSC','NRA','NSA','NRO','NSO','NRF','NSF','NRT','NST','TBA','NR') AND 
                            REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(pm.partIntPartNumber,'-',''),'*',''),' ',''),'_',''),'/','') LIKE :term 
                            GROUP BY pm.partIntPartNumber,i.BrandName", ['term' => '%'.$searchterm.'%']);

        if(!empty($premium) && count($premium) > 0) {
            // Create object for competitors title
            $premiumTitle        = new stdClass();
            $premiumTitle->id    = 'label';
            $premiumTitle->label = 'Competitors Interchanges';

            array_push($products, $premiumTitle);
            $products = array_merge($products, $premium);
            unset($premiumTitle);
        }
        unset($premiumId);
        unset($premium);
        // return $this->sendResponse($products, 'success');
        return json_encode($products);
    }



    public function parttype(Request $request,$searchterm)
    {
        $products      = [];
        $search_length = strlen($searchterm);
        $pattern       = '/^[a-zA-Z0-9\-_.*\/\s]+$/';
        // Filter input search term
        if (!preg_match($pattern, $searchterm) || $search_length > 30) {
            echo json_encode($products);
            exit();
        }
        
        
        //split the string with space and search if keyword is present in parttypemaster
        $searchname1 = $searchterm;
        $split_term_array = explode(" ",$searchname1);

        $split_bindings = [];
        $split_conditions = [];
        foreach ($split_term_array as $i => $word) {
            $split_bindings['pt'.$i] = '%'.$word.'%';
            $split_conditions[] = 'partTypename LIKE :pt'.$i;
        }
        $parttypename_result = DB::connection(self::$main_db)->select("SELECT partTypename FROM parttype_master WHERE ".implode(' OR ', $split_conditions), $split_bindings);

        if(!empty($parttypename_result) && count($split_term_array) > 1) {

            $array_match = [];
            $final_ptid = [];
            $ptid ='';
            $concat_pt_string = '';

            $final_string = $searchname1;
            
            foreach ($parttypename_result as $key => $value) {
                $pt = $value->partTypename;

                //for each keyword,check if keyword is present in each parttypename string
                $foo = array_filter($split_term_array, function($obj) use ($pt,&$array_match) {
                    
                    if(stripos($pt,$obj) !== false) {
                        if(strlen($obj) > 1) {
                            array_push($array_match,$obj);
                            return TRUE;
                        }
                    }
                    
                });
            }

            //remove duplicate words
            $arr_match = array_unique($array_match);
            //if keyword matches the parttypename string
            if(count($arr_match)>0) {

                //replace the keywords which are related to parttypename with empty string(to search in pgi_web_dynamic_search_flat_ids table)
                $searchname1 = str_replace($arr_match,'',$searchname1);
                $final_string = trim($searchname1);

                if($final_string!='') {

                    //get the ids of parttypename which has all the keywords related to partttypename
                    $join_pt_term = implode(" ",$arr_match);
                    $filtered_bindings = [];
                    $filtered_conditions = [];
                    foreach (explode(' ', $join_pt_term) as $i => $word) {
                        $filtered_bindings['pt'.$i] = '%'.$word.'%';
                        $filtered_conditions[] = 'partTypename LIKE :pt'.$i;
                    }
                    $filtered_result = DB::connection(self::$main_db)->select("SELECT PartTerminologyID as partTypeid FROM parttype_master WHERE ".implode(' AND ', $filtered_conditions), $filtered_bindings);

                    foreach($filtered_result as $fr) {
                        array_push($final_ptid,$fr->partTypeid);
                    }

                    if(count($final_ptid)>0) {

                        $ptid = implode(",",$final_ptid); //parttypeids

                        $replace="\"'\"";
                        

                        $final_string = str_replace('-','',$final_string);
                        $appl_bindings = [];
                        $appl_conditions = [];
                        foreach (explode(' ', $final_string) as $i => $word) {
                            $appl_bindings['appl'.$i] = '%'.$word.'%';
                            $appl_conditions[] = "REPLACE(dsf.YMME_Concatenated,'-','') LIKE :appl".$i;
                        }
                        $appl_string = implode(' and ', $appl_conditions);


                        // $pro = DB::connection(self::$aces_vcdb)->select(DB::raw("SELECT STRAIGHT_JOIN bv.YearID,bv.MakeID,bv.ModelID,ids.BaseVehicleID,GROUP_CONCAT(DISTINCT eb.EngineBaseID) as EngineBaseID,CAST(bv.YearID AS char) as year,TRIM(ma.MakeName) AS make,TRIM(mo.ModelName) as model,CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L')) AS engine 
                        //     FROM pgi_web_dynamic_search_flat dsf JOIN pgi_web_dynamic_search_flat_ids ids ON dsf.YMME_ID=ids.YMME_Target_ID 
                        //     JOIN basevehicle bv ON ids.BaseVehicleID=bv.BaseVehicleID 
                        //     JOIN make ma ON bv.MakeID = ma.MakeID 
                        //     JOIN model mo ON bv.ModelID = mo.ModelID 
                        //     JOIN engineconfig ec ON ids.EngineConfigID = ec.EngineConfigID 
                        //     JOIN enginebase eb ON ec.EngineBaseID = eb.EngineBaseID 
                        //     LEFT JOIN  $this->pro.fueltype_web_display_mappings ft ON ec.FuelTypeID = ft.FuelTypeID JOIN  $this->pro.applications a ON (ids.BaseVehicleID=a.BaseVehicleID AND eb.EngineBaseID=a.EngineBaseID)
                        //     JOIN $this->pro.partNumberInfo pn ON a.partnumber=pn.partNumber
                        //     WHERE REPLACE(dsf.YMME_Concatenated,'-','') LIKE '%$appl_string%' AND pn.partType IN($ptid) 
                        //     GROUP BY a.BaseVehicleID,eb.Liter 
                        //     ORDER BY year DESC,make,model,engine"));
                        // $pro = DB::connection(self::$aces_vcdb)->select(DB::raw("SELECT STRAIGHT_JOIN CONCAT(bv.YearID, '!', bv.MakeID, '!', bv.ModelID, '!', GROUP_CONCAT(DISTINCT eb.EngineBaseID)) as id, CONCAT(CAST(bv.YearID AS char), ' ', TRIM(ma.MakeName), ' ', TRIM(mo.ModelName), ' ', CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))) as label, CONCAT(ids.BaseVehicleID, '===', CAST(bv.YearID AS char), '!', TRIM(ma.MakeName), '!', TRIM(mo.ModelName), '!', CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))) as value  
                        //     FROM pgi_web_dynamic_search_flat dsf JOIN pgi_web_dynamic_search_flat_ids ids ON dsf.YMME_ID=ids.YMME_Target_ID 
                        //     JOIN basevehicle bv ON ids.BaseVehicleID=bv.BaseVehicleID 
                        //     JOIN make ma ON bv.MakeID = ma.MakeID 
                        //     JOIN model mo ON bv.ModelID = mo.ModelID 
                        //     JOIN engineconfig ec ON ids.EngineConfigID = ec.EngineConfigID 
                        //     JOIN enginebase eb ON ec.EngineBaseID = eb.EngineBaseID 
                        //     LEFT JOIN  $this->pro.fueltype_web_display_mappings ft ON ec.FuelTypeID = ft.FuelTypeID JOIN  $this->pro.applications a ON (ids.BaseVehicleID=a.BaseVehicleID AND eb.EngineBaseID=a.EngineBaseID)
                        //     JOIN $this->pro.partNumberInfo pn ON a.part_id=pn.part_id
                        //     WHERE REPLACE(dsf.YMME_Concatenated,'-','') LIKE '%$appl_string%' AND pn.partType IN($ptid) 
                        //     GROUP BY a.BaseVehicleID,eb.Liter 
                        //     ORDER BY CAST(bv.YearID AS char) DESC, TRIM(ma.MakeName), TRIM(mo.ModelName), CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))"));
                        $pro = DB::connection(self::$aces_vcdb)->select("SELECT STRAIGHT_JOIN CONCAT(bv.YearID, '!', bv.MakeID, '!', bv.ModelID, '!', GROUP_CONCAT(DISTINCT eb.EngineBaseID)) as id, CONCAT(CAST(bv.YearID AS char), ' ', TRIM(ma.MakeName), ' ', TRIM(mo.ModelName), ' ', CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))) as label, CONCAT(dsf.BaseVehicleID, '===', CAST(bv.YearID AS char), '!', TRIM(ma.MakeName), '!', TRIM(mo.ModelName), '!', CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))) as value  
                            FROM $this->pro.pgi_web_dynamic_search_flat dsf
                            JOIN basevehicle bv ON dsf.BaseVehicleID=bv.BaseVehicleID 
                            JOIN make ma ON bv.MakeID = ma.MakeID 
                            JOIN model mo ON bv.ModelID = mo.ModelID 
                            JOIN engineconfig ec ON dsf.EngineConfigID = ec.EngineConfigID 
                            JOIN enginebase eb ON ec.EngineBaseID = eb.EngineBaseID 
                            LEFT JOIN  $this->pro.fueltype_web_display_mappings ft ON ec.FuelTypeID = ft.FuelTypeID JOIN  $this->pro.applications a ON (dsf.BaseVehicleID=a.BaseVehicleID AND eb.EngineBaseID=a.EngineBaseID)
                            JOIN $this->pro.partNumberInfo pn ON a.part_id=pn.part_id
                            WHERE $appl_string AND pn.PartTerminologyID IN($ptid) 
                            GROUP BY a.BaseVehicleID,eb.Liter 
                            ORDER BY CAST(bv.YearID AS char) DESC, TRIM(ma.MakeName), TRIM(mo.ModelName), CONCAT_WS(' ', CONCAT(NULLIF(TRIM(`eb`.`Liter`),'-'), 'L'))", $appl_bindings);

                            if (!empty($pro) && count($pro) > 0) {
                                // Create object for applications title
                                $appTitle        = new stdClass();
                                $appTitle->id    = 'label';
                                $appTitle->label = 'Applications';
                    
                                array_push($products, $appTitle);
                                $products = array_merge($products, $pro);
                                unset($appTitle);

                            }
                            unset($pro);

                    }
                }
                else {
                    $products[0]["parttype"]='No';
                }
            }
        }
        else {
            if(!empty($parttypename_result)) {
                $products[0]["parttype"]='No22';
            }
        }
    
        return json_encode($products);
    
    }

    public function partInterchangeSuperseded(Request $request,$partNumber)
    {

        $partNumber = urldecode($partNumber);
        
        // $results = PartNumberInfo::select("partNumberInfo.EI_PTS","partNumberInfo.partType","pm.partTypename")
        //                 ->join('parttype_master as pm', 'pm.partTypeid', '=', 'partNumberInfo.partType')
        //                 ->where('partNumberInfo.partnumber', $partNumber)
        //                 ->get();
        $results = PartNumberInfo::select(DB::raw("partNumberInfo.PartTerminologyID as partType"),"pm.partTypename")
                        ->join('parttype_master as pm', 'pm.PartTerminologyID', '=', 'partNumberInfo.PartTerminologyID')
                        ->where('partNumberInfo.partNumber', $partNumber)
                        ->get();

        return $this->sendResponse($results, 'success');
    }

    public function noResultCount(Request $request,$searchterm){
        $curentMonth    = date('m');
        $curentYear     = date('Y');
        $cnt            = DB::connection(self::$main_db)
                            ->select("SELECT n_id FROM not_found_applications where missing_search=:term", ['term' => $searchterm]);

        if(empty($cnt)) {
            DB::connection(self::$main_db)
                    ->insert("INSERT INTO not_found_applications (n_id,missing_search,app_year,app_month,count_of_app) VALUES ('',:term,:year,:month,'1')", ['term' => $searchterm, 'year' => $curentYear, 'month' => $curentMonth]);
        } else {
            $appId = $cnt[0]->n_id;
            DB::connection(self::$main_db)->update("UPDATE not_found_applications SET count_of_app=count_of_app+1 WHERE n_id=:id", ['id' => $appId]);
        }
        $wpdb = [];
        return $this->sendResponse($wpdb, 'success');
    }

    public function vinSearch(Request $request,$vinsearch)
    {
        
        $response_data='{"res":"nodata"}';

        if($vinsearch!='') 
        {
            $vin = $vinsearch;

            try {

                // Initialize Guzzle client
                $client = new Client();
                $apiUrl = 'https://vintelligence.spglobal.com/okta';
                $response = $client->request('POST', $apiUrl, [
                    'headers' => [
                        'username' => 'PGIAPISHARE@PREMIUMGUARD.COM',
                        'password' => 'P4u9Ap@m83!',
                    ]
                ]);
        
        
        
                // Get the body of the response
                $body = $response->getBody();
                $data = json_decode($body, true);
        
                if(count($data)>0) {
        
                    $get_access_token = $data['access_token'];
        
                    if($get_access_token!='') {
                        $decodeVinUrl = 'https://vintelligence.spglobal.com/vintelligence/decodeVin';
        
                        $vindatabody = [
                            'requiredFieldsCSVs'=>'',
                            'vinRequests' => [
                                [
                                    'make' => '',
                                    "trim" => '',
                                    'vin' => $vin,
                                    "year" => '',
                                ]
                                
                            ],
                        ];
        
                        $finalbody = json_encode($vindatabody,JSON_PRETTY_PRINT);
        
                        $responseVin = $client->request('POST', $decodeVinUrl, [
                            'json' => $vindatabody,
                            'headers' => [
                                'accesstoken' => $get_access_token,
                            ]
                        ]);
        
        
                        // Get the body of the response
                        $vinBody = $responseVin->getBody();
                        $vindata = json_decode($vinBody);
        
                        $finalresult = $vindata[0];
        
                        if($finalresult->returnCode=='0') {


                            $get_data=[];

                            for($i=0;$i<count($finalresult->fields);$i++){
                                if (strpos($finalresult->fields[$i]->name, 'ACES_BASE_VEHICLE') !== false) {
                                    array_push($get_data,$finalresult->fields[$i]->value);
                                    
                                }
                                if (strpos($finalresult->fields[$i]->name, 'ACES_ENGINE_BASE_ID') !== false) {
                                    array_push($get_data,$finalresult->fields[$i]->value);
                                   
                                }
                                if(preg_match('(ACES_YEAR_ID|ACES_MAKE_NAME|ACES_MODEL_NAME|ACES_LITERS)', $finalresult->fields[$i]->name) === 1) {
                                    array_push($get_data,$finalresult->fields[$i]->value);
                                }
                    
                            }


                            if($get_data!=NULL)
                            {
                                $split_response=implode(',',$get_data);
                                $response_data='{"res":"'.$split_response.'"}';
                            }
                        }
                    }
                }
        
            }  catch (Exception $e) {
                echo $e->getMessage();
            }
        
        }

        return $response_data;
    }
}
