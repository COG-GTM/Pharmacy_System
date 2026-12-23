<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Webpatser\Countries\Countries;

class CountriesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        //Empty the countries table
        DB::table(\Config::get('countries.table_name'))->delete();

        //Get all of the countries
        $countries = (new Countries())->getList();
        $nextId = 1;
        foreach ($countries as $countryId => $country) {
            $id = is_int($countryId) ? $countryId : $nextId++;
            DB::table(\Config::get('countries.table_name'))->insert(array(
                'id' => $id,
                'capital' => $country['capital'] ?? null,
                'citizenship' => $country['citizenship'] ?? null,
                'country_code' => $country['country-code'] ?? '',
                'currency' => $country['currency'] ?? ($country['currency_name'] ?? null),
                'currency_code' => $country['currency_code'] ?? null,
                'currency_sub_unit' => $country['currency_sub_unit'] ?? null,
                'currency_decimals' => $country['currency_decimals'] ?? null,
                'full_name' => $country['full_name'] ?? null,
                'iso_3166_2' => $country['iso_3166_2'] ?? '',
                'iso_3166_3' => $country['iso_3166_3'] ?? '',
                'name' => $country['name'] ?? '',
                'region_code' => $country['region-code'] ?? '',
                'sub_region_code' => $country['sub-region-code'] ?? '',
                'eea' => (bool) ($country['eea'] ?? false),
                'calling_code' => $country['calling_code'] ?? null,
                'currency_symbol' => $country['currency_symbol'] ?? null,
                'flag' => $country['flag'] ?? null,
            ));
        }
    }
}