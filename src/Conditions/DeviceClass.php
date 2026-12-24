<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

/**
 * The coarse class of device a visit comes from, read from its user agent.
 *
 * The ruleset is deliberately small: it reads only the `User-Agent` header,
 * keeps nothing and asks no outside service. It knows a phone, a tablet and a
 * desktop by the tokens their browsers send, and answers null for an empty or
 * unrecognized agent, such as a command-line client or a crawler that names no
 * device, and for a television. A crawler that sends a phone's or a desktop's
 * agent, as Google's smartphone crawler does, reads as that device. An iPad on
 * iPadOS 13 or later asks for desktop sites and sends a Mac's agent, so it reads
 * as a desktop.
 */
enum DeviceClass: string
{
    case Phone = 'phone';
    case Tablet = 'tablet';
    case Desktop = 'desktop';

    /**
     * Tokens a television's agent carries: Android TV, a Fire TV stick (`AFT` and a model letter), or a smart TV.
     */
    private const string TELEVISION = '/\b(?:TV|AFT[A-Z]+|SMART-TV|SmartTV|HbbTV|Web0S|CrKey)\b/';

    /**
     * Tokens only a tablet's agent carries: an iPad, an agent that names itself a tablet, or an Amazon tablet.
     */
    private const string TABLET = '/\b(?:iPad|Tablet|PlayBook|Kindle|Silk)\b/i';

    /**
     * Tokens a phone's agent carries.
     */
    private const string PHONE = '/\b(?:iPhone|iPod|Windows Phone|BlackBerry|BB10|Opera Mini|IEMobile|Mobile)\b/i';

    /**
     * Tokens a desktop operating system's agent carries.
     */
    private const string DESKTOP = '/\b(?:Windows NT|Macintosh|X11|CrOS|Linux)\b/i';

    /**
     * The class of the device a user agent describes, or null when it is empty or not recognized.
     *
     * @param  ?string  $userAgent  The `User-Agent` header, if sent.
     */
    public static function fromUserAgent(?string $userAgent): ?self
    {
        // An empty agent names no device
        if ($userAgent === null || trim($userAgent) === '') {
            return null;
        }

        // A television's agent also carries tablet and desktop tokens, so it is set aside first
        if (preg_match(self::TELEVISION, $userAgent) === 1) {
            return null;
        }

        // Check the tablet tokens next: an iPad's agent also says "Mobile"
        if (preg_match(self::TABLET, $userAgent) === 1) {
            return self::Tablet;
        }

        // An Android agent without "Mobile" is a tablet's, by Android's own convention
        if (preg_match('/\bAndroid\b/i', $userAgent) === 1) {
            return preg_match('/\bMobile\b/i', $userAgent) === 1 ? self::Phone : self::Tablet;
        }

        if (preg_match(self::PHONE, $userAgent) === 1) {
            return self::Phone;
        }

        return preg_match(self::DESKTOP, $userAgent) === 1 ? self::Desktop : null;
    }
}
