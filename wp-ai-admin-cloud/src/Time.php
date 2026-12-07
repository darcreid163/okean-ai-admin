<?php
declare(strict_types=1);
namespace WPAICloudGateway;

/**
 * Cloud timestamps are stored and exchanged as UTC instants.
 * Human-facing server output is rendered in the fixed Europe/Moscow zone.
 */
final class Time {
    public const ZONE = 'Europe/Moscow';

    public static function format(int|string $value,string $format='Y-m-d H:i:s'): string {
        try {
            if (is_string($value) && trim($value)==='') return '';
            $utc=new \DateTimeZone('UTC');
            if (is_int($value) || (is_string($value) && preg_match('/^-?[0-9]{1,12}$/D',$value))) {
                $date=new \DateTimeImmutable('@'.(string)$value);
            } elseif (is_string($value) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$value)) {
                $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,$utc);
                if (!$date) return '';
            } else {
                $date=new \DateTimeImmutable((string)$value,$utc);
            }
            return $date->setTimezone(new \DateTimeZone(self::ZONE))->format($format);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function label(): string {
        return 'МСК (Europe/Moscow, UTC+3)';
    }
}
