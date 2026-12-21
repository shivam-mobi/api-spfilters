<?php


namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;


use Illuminate\Http\Request;
use App\Http\Controllers\api\ResponseController as ResponseController;

use Illuminate\Support\Facades\{DB, Log};




class StatisticsController extends ResponseController
{

    public static $aces_vcdb = 'vcdb';
    public static $main_db = 'mysql';

    public function index(Request $request) {

        if(count($request->all()) >= 1)
        {   

            // Log::info($request->all());

            $lookup_flag = !empty($request['lookup_flag'])  ? $request['lookup_flag'] : '';

            $curentYear=date('Y');
            $curentMonth=date('m');

            if($lookup_flag!='') {
                $col_name = '';
                if($lookup_flag=='application'){
                    $col_name = 'application_lookups';
                }
                elseif($lookup_flag=='keyword') {
                    $col_name = 'keyword_lookups';
                }
                else {
                    $col_name = 'vin_lookups';
                }
                
                $cnt = DB::connection(self::$main_db)->select("SELECT id,".$col_name." FROM lookups_statistics_app where app_year=:year and app_month=:month", ['year' => $curentYear, 'month' => $curentMonth]);

                if(empty($cnt)) {
                    DB::connection(self::$main_db)->insert("INSERT INTO lookups_statistics_app (app_year,app_month,".$col_name.") VALUES (:year,:month,1)", ['year' => $curentYear, 'month' => $curentMonth]);
                }
                else {
                    $get_id = $cnt[0]->id;
                    $count=$cnt[0]->$col_name;
                    $count = $count+1;
                    DB::connection(self::$main_db)->update("UPDATE lookups_statistics_app SET ".$col_name." = :count WHERE id = :id", ['count' => $count, 'id' => $get_id]);
                }
                $wpdb = [];

                // Log::info($wpdb);

                

            }


            $top25flag = !empty($request['top25flag'])  ? $request['top25flag'] : '';
            $top25label = !empty($request['label'])  ? $request['label'] : '';

            if($top25flag!='' && $top25label!='') {

                $col_name = '';
                if($top25flag=='application') {
                    $col_name = 'applications_statistics_app';
                }
                else {
                    $col_name = 'crossref_statistics_app';
                }


                $cnt = DB::connection(self::$main_db)->select("SELECT id FROM $col_name WHERE app_year=:year AND app_month=:month AND label=:label", ['year' => $curentYear, 'month' => $curentMonth, 'label' => $top25label]);

                // Log::info($cnt);
                if(empty($cnt)) {
                    DB::connection(self::$main_db)->insert("INSERT INTO $col_name (app_month,app_year,label,label_count) VALUES (:month,:year,:label,'1')", ['month' => $curentMonth, 'year' => $curentYear, 'label' => $top25label]);
                }
                else {
                    $get_id = $cnt[0]->id;
                    DB::connection(self::$main_db)->update("UPDATE $col_name SET label_count=label_count+1 WHERE id = :id", ['id' => $get_id]);
                }
                $wpdb = [];

            }

        
                return $this->sendResponse($wpdb, 'success');
           

        }
        
        return $this->sendError('No parameters found');
    }

    public function insert_device_tokens(Request $request) {
        $fcmToken = !empty($request['fcmToken'])  ? $request['fcmToken'] : '';
        if(!empty($fcmToken)) {
            DB::connection(self::$main_db)
            ->insert("INSERT INTO app_device_tokens (device_token) VALUES (?) ON DUPLICATE KEY UPDATE device_token = device_token", [$fcmToken]);
        }
    }

}
