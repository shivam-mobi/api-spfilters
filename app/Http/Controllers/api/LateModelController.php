<?php

namespace App\Http\Controllers\api;



use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Controllers\api\ResponseController as ResponseController;
use App\Models\{Application, PartTypeMaster, Years};
use Illuminate\Support\Facades\{DB, Log};

class LateModelController extends ResponseController
{

    public static $aces_vcdb = 'vcdb';
    public static $main_db = 'mysql';

    protected $image_path;
    protected $default_path;


    public function __construct() {
        $this->pro = config('global.databases.pro');
        $this->vcdb = config('global.databases.vcdb');
        $this->image_path = config('global.databases.imagepath');
        $this->default_path =  config('global.databases.defaultpath');
    }
    public function index(Request $request)
    {

        $products["years"] = Years::from('year as y')
            ->select('y.YearID as year')->distinct()
            ->join(DB::raw('(SELECT DISTINCT(YearID) as year FROM '.$this->pro .'.applications) as a'), 'y.YearID', '=', 'a.year')
            ->orderBy('y.YearID','DESC')
            ->limit(3)
            ->get();

        return $this->sendResponse($products, 'success');
    }

    public function allresult(Request $request,$year,$id=null,$parttypename=null)
    {
        if($id==null && $parttypename==null) {
            $id             = 1;
            $parttypename   = 'Oil Filter';
        }

        // $products["parttypes"] = DB::connection(self::$main_db)
        //                         ->select(DB::raw("SELECT CASE WHEN partTypeid = 1 then 'Oil Filter' ELSE partTypename END AS partTypename 
        //                         FROM parttype_master WHERE partTypeid IN(1,2,3,4,5,8) 
        //                         ORDER BY FIELD(partTypeid,1,2,3,4,5,8)"));

        // $partTypeArray = array("1"=>[1,7,12],"2"=>[2,13],"3"=>[3,16],"4"=>[4],"5"=>[5],"6"=>[8,9,11,15,17]);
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

        $partTypeArray=array("1"=>[5340],"2"=>[6192],"3"=>[6832],"4"=>[6200,6216],"5"=>[8600,10964],"6"=>[8852,11713,47330]);

        if($year!='' && $id!='' && $parttypename!='') {

            $parttypename   = str_replace(' ', '-',$parttypename);
            $parttypeid     = implode(',',$partTypeArray[$id]);

            $get_partnumbers = DB::connection(self::$main_db) 
                                // ->select(DB::raw("SELECT p.partnumber,TRIM(ma.MakeName) AS make,TRIM(mo.ModelName) AS model,p.partType 
                                // FROM applications a JOIN $this->vcdb.make ma ON a.MakeID = ma.MakeID 
                                // JOIN $this->vcdb.model mo ON a.ModelID = mo.ModelID 
                                // JOIN partNumberInfo p ON a.partnumber=p.partNumber 
                                // WHERE p.partType IN (".$parttypeid.") AND a.YearID=$year AND 
                                // p.partnumber NOT LIKE 'MG%' AND 
                                // p.partnumber NOT IN('NSO','NSA','NSC','NSF','NST','NRO','NRA','NRC','NRF','NRT','TBA','NR') 
                                // GROUP BY a.partnumber 
                                // ORDER BY CAST(digits(a.partnumber) AS UNSIGNED) DESC"));
                                ->select("SELECT p.partNumber as partnumber,TRIM(ma.MakeName) AS make,TRIM(mo.ModelName) AS model,p.PartTerminologyID as partType 
                                FROM applications a JOIN $this->vcdb.make ma ON a.MakeID = ma.MakeID 
                                JOIN $this->vcdb.model mo ON a.ModelID = mo.ModelID 
                                JOIN partNumberInfo p ON a.part_id=p.part_id 
                                WHERE p.PartTerminologyID IN (".$parttypeid.") AND a.YearID=:year AND 
                                p.partNumber NOT LIKE 'MG%' AND 
                                p.partNumber NOT IN('NSO','NSA','NSC','NSF','NST','NRO','NRA','NRC','NRF','NRT','TBA','NR') 
                                GROUP BY p.partNumber 
                                ORDER BY CAST(digits(p.partNumber) AS UNSIGNED) DESC", ['year' => $year]);


            if(count($get_partnumbers) > 0) {
                foreach ($get_partnumbers as $key => $value) { 
                    $part       = $value->partnumber;
                    $part_split = substr($part,0,2);
                    $part_upper = strtoupper($part_split);
    
                    if($part_upper == "DF") {
                        $partTypeName = "Diesel-Fuel-Filter";
                    } else {
                        $partTypeName = $parttypename;
                    }

                    $make   = $value->make;
                    $model  = $value->model;
                    $make   = str_replace(' ', '-',$make);
                    $model  = str_replace(' ', '-',$model);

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
                        $value->image_path = $this->image_path.$productImg[0]->fileName;
                    } else {
                      
                        if($id==6) {
                            $value->image_path = $this->default_path.'PgFilterLookupREARWIPER.png';
                        }
                        else {
                            $value->image_path = $this->default_path.'filterType'.$id.'.png';
                        }
                    }

                    $value->year            = $year;
                    $value->make            = $make;
                    $value->model           = $model;
                    $value->partTypeName    = $partTypeName;

                }  
            }
            $products["allresult"] = $get_partnumbers;
            return json_encode($products);
        }
    }

}
