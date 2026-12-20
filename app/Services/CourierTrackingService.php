<?php

namespace App\Services;

class CourierTrackingService
{
    /**
     * Map courier code to standard tracking URL template.
     */
    public static function getDefaultTemplate(string $code): string
    {
        return match (strtolower(trim($code))) {
            'jne' => 'https://www.jne.co.id/id/tracking/trace/{tracking_number}',
            'jnt', 'j&t' => 'https://www.jet.co.id/track?awb={tracking_number}',
            'lion', 'lion_parcel' => 'https://lionparcel.com/track/{tracking_number}',
            'spx', 'shopee' => 'https://spx.co.id/track?tracking_number={tracking_number}',
            'pos', 'pos_indonesia' => 'https://www.posindonesia.co.id/id/tracking/{tracking_number}',
            'ninja', 'ninjavan' => 'https://www.ninjaxpress.co/id-id/tracking?id={tracking_number}',
            'sicepat' => 'https://www.sicepat.com/checkAwb/{tracking_number}',
            'gosend', 'sameday' => 'https://cekresi.com/?noresi={tracking_number}',
            default => 'https://cekresi.com/?noresi={tracking_number}',
        };
    }

    public static function generateTrackingUrl(?string $courierCode, ?string $trackingNumber): ?string
    {
        if (!$trackingNumber) {
            return null;
        }

        $template = self::getDefaultTemplate($courierCode ?? 'other');
        return str_replace('{tracking_number}', urlencode($trackingNumber), $template);
    }
}

