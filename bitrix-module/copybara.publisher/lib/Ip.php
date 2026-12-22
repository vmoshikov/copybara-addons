<?php
namespace Copybara\Publisher;

class Ip
{
    public static function isBlocked($ip)
    {
        $ip = trim((string) $ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return true;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }
        // Cloud metadata
        if ($ip === '169.254.169.254' || $ip === 'fd00:ec2::254') {
            return true;
        }
        return false;
    }

    public static function inCidr($ip, $cidr)
    {
        $ip = trim((string) $ip);
        $cidr = trim((string) $cidr);
        if ($ip === '' || $cidr === '') {
            return false;
        }
        if (strpos($cidr, '/') === false) {
            return strcasecmp($ip, $cidr) === 0;
        }
        list($subnet, $mask) = explode('/', $cidr, 2);
        $mask = (int) $mask;
        $ipBin = @inet_pton($ip);
        $subBin = @inet_pton($subnet);
        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            return false;
        }
        $len = strlen($ipBin);
        $max = $len * 8;
        if ($mask < 0 || $mask > $max) {
            return false;
        }
        $bytes = intdiv($mask, 8);
        $bits = $mask % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
            return false;
        }
        if ($bits === 0) {
            return true;
        }
        $maskByte = chr((0xFF << (8 - $bits)) & 0xFF);
        return ((ord($ipBin[$bytes]) & ord($maskByte)) === (ord($subBin[$bytes]) & ord($maskByte)));
    }

    public static function inList($ip, array $cidrs)
    {
        foreach ($cidrs as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }
}
