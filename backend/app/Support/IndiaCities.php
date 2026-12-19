<?php

namespace App\Support;

final class IndiaCities
{
    /**
     * @return list<string>
     */
    public static function forState(string $state): array
    {
        $cities = self::all()[$state] ?? [];

        foreach (self::all() as $known => $list) {
            if (strcasecmp($known, $state) === 0) {
                return $list;
            }
        }

        return $cities;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function all(): array
    {
        return [
            'Andaman and Nicobar Islands' => ['Port Blair'],
            'Andhra Pradesh' => ['Visakhapatnam', 'Vijayawada', 'Guntur', 'Nellore', 'Tirupati', 'Kakinada'],
            'Arunachal Pradesh' => ['Itanagar', 'Naharlagun', 'Tawang'],
            'Assam' => ['Guwahati', 'Silchar', 'Dibrugarh', 'Jorhat', 'Tezpur'],
            'Bihar' => ['Patna', 'Gaya', 'Bhagalpur', 'Muzaffarpur', 'Purnia'],
            'Chandigarh' => ['Chandigarh'],
            'Chhattisgarh' => ['Raipur', 'Bhilai', 'Bilaspur', 'Korba', 'Durg'],
            'Dadra and Nagar Haveli and Daman and Diu' => ['Daman', 'Diu', 'Silvassa'],
            'Delhi' => ['New Delhi', 'Delhi'],
            'Goa' => ['Panaji', 'Margao', 'Vasco da Gama', 'Mapusa'],
            'Gujarat' => ['Ahmedabad', 'Surat', 'Vadodara', 'Rajkot', 'Gandhinagar', 'Bhavnagar', 'Jamnagar', 'Junagadh'],
            'Haryana' => ['Gurugram', 'Faridabad', 'Panipat', 'Ambala', 'Karnal', 'Hisar'],
            'Himachal Pradesh' => ['Shimla', 'Dharamshala', 'Mandi', 'Solan', 'Kullu'],
            'Jammu and Kashmir' => ['Srinagar', 'Jammu', 'Anantnag', 'Baramulla'],
            'Jharkhand' => ['Ranchi', 'Jamshedpur', 'Dhanbad', 'Bokaro', 'Hazaribagh'],
            'Karnataka' => ['Bengaluru', 'Mysuru', 'Mangaluru', 'Hubballi', 'Belagavi', 'Mangalore'],
            'Kerala' => ['Thiruvananthapuram', 'Kochi', 'Kozhikode', 'Thrissur', 'Kollam'],
            'Ladakh' => ['Leh', 'Kargil'],
            'Lakshadweep' => ['Kavaratti'],
            'Madhya Pradesh' => ['Bhopal', 'Indore', 'Gwalior', 'Jabalpur', 'Ujjain'],
            'Maharashtra' => ['Mumbai', 'Pune', 'Nagpur', 'Nashik', 'Thane', 'Aurangabad', 'Navi Mumbai'],
            'Manipur' => ['Imphal'],
            'Meghalaya' => ['Shillong', 'Tura'],
            'Mizoram' => ['Aizawl', 'Lunglei'],
            'Nagaland' => ['Kohima', 'Dimapur'],
            'Odisha' => ['Bhubaneswar', 'Cuttack', 'Rourkela', 'Puri', 'Sambalpur'],
            'Puducherry' => ['Puducherry', 'Karaikal'],
            'Punjab' => ['Ludhiana', 'Amritsar', 'Jalandhar', 'Patiala', 'Mohali'],
            'Rajasthan' => ['Jaipur', 'Jodhpur', 'Udaipur', 'Kota', 'Ajmer', 'Bikaner'],
            'Sikkim' => ['Gangtok', 'Namchi'],
            'Tamil Nadu' => ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Salem', 'Tirunelveli'],
            'Telangana' => ['Hyderabad', 'Warangal', 'Nizamabad', 'Karimnagar'],
            'Tripura' => ['Agartala'],
            'Uttar Pradesh' => ['Lucknow', 'Kanpur', 'Noida', 'Ghaziabad', 'Varanasi', 'Agra', 'Prayagraj', 'Meerut'],
            'Uttarakhand' => ['Dehradun', 'Haridwar', 'Haldwani', 'Roorkee', 'Rishikesh'],
            'West Bengal' => ['Kolkata', 'Howrah', 'Durgapur', 'Siliguri', 'Asansol'],
        ];
    }
}
