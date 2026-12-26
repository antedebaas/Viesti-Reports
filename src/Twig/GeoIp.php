<?php
namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

use GpsLab\Bundle\GeoIP2Bundle\Reader\ReaderFactory;
use GeoIp2\Database\Reader;

class GeoIp extends AbstractExtension
{
    private $reader;
    private $cityDatabasePath = __DIR__ . '/../../var/GeoLite2/GeoLite2-City.mmdb';
    private $countryDatabasePath = __DIR__ . '/../../var/GeoLite2/GeoLite2-Country.mmdb';


    public function __construct(Reader $reader)
    {
        $this->reader = $reader;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('geoip', [$this, 'geoipFunction'], ['is_safe' => ['html']]),
        ];
    }

    public function geoipFunction($type, $ip)
    {

        if (empty($ip)) {
            return '';
        }
        $domain = null;
        if (is_array($ip)) {
            $domain = $ip[1];
            $ip = $ip[0];
        }

        $rawIp = $ip;
        $rawDomain = $domain;

        try {
            $iso = strtolower($this->reader->country($rawIp)->country->isoCode);
        } catch (\Exception $e) {
            $iso = '';
        }
        if (!preg_match('/^[a-z]{2}$/', $iso)) {
            $iso = '';
        }

        // This function is registered with is_safe=html, therefore every
        // dynamic part must be escaped here. The values originate from
        // externally supplied DMARC/SMTP-TLS reports (e.g. source IP or
        // envelope-from) and must not be rendered as raw HTML (XSS).
        $ip = htmlspecialchars((string) $rawIp, ENT_QUOTES, 'UTF-8');
        $domain = is_null($rawDomain) ? null : htmlspecialchars((string) $rawDomain, ENT_QUOTES, 'UTF-8');

        try {
            switch ($type) {
                case 'country':
                case 'default':
                    $response = '<span class="flag flag-xxs flag-country-'.$iso.'"></span>';

                    if (!is_null($domain)) {
                        return $domain.' '.$response;
                    } else {
                        return $ip.' '.$response;
                    }

                default:
                    return $ip;
            }
        }
        catch (\Exception $e) {
            return $ip;
        }
    }
}