<?php

namespace App\Support;

class IndianStates
{
    /** GST state code => state name */
    public const LIST = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh',
        '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh',
        '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur',
        '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal',
        '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
        '97' => 'Other Territory', '96' => 'Foreign Country',
    ];

    public static function names(): array
    {
        $names = array_values(self::LIST);
        sort($names);

        return $names;
    }

    public static function code(?string $state): ?string
    {
        $code = array_search($state, self::LIST, true);

        return $code === false ? null : $code;
    }

    public static function fromGstin(?string $gstin): ?string
    {
        return $gstin ? (self::LIST[substr($gstin, 0, 2)] ?? null) : null;
    }
}
