<?php

namespace Tobuli\Helpers\SMS;

/**
 * MotoTrack: keeps every SMS that goes to a CUSTOMER's phone free of technical / confidential
 * tracker data (IMEI, protocol, SIM number, device password).
 *
 * Used by: SMS templates (alerts, device expiring / expired, service, sharing ...),
 * the DGePay payment / activation SMS and the expiry SMS of devices:expiry_supervisor.
 *
 * NOT used for the activation commands sent to the tracker's own SIM card
 * (those must contain the server address and APN to work).
 */
class CustomerSmsText
{
    /** Template placeholders that must never be filled into a customer SMS. */
    const BLOCKED = '\[(?:[a-z0-9_]+\.)*(?:imei|protocol|sim_number|authentication)\]';

    /** Labels that usually stand in front of those placeholders. */
    const LABELS = '(?:imei|protocol|sim(?:\s*(?:no|number))?|device\s+password|password)';

    /**
     * Removes blocked placeholders (and their labels) from an SMS template before it is filled in.
     * "Device [device.name] (IMEI: [device.imei]) is expiring" -> "Device [device.name] is expiring"
     */
    public static function cleanTemplate(?string $template): string
    {
        $text = (string) $template;

        // templates without blocked placeholders are returned exactly as they are
        if (!preg_match('/' . self::BLOCKED . '/iu', $text)) {
            return $text;
        }

        // "(IMEI: [device.imei])"
        $text = preg_replace('/[ \t]*\(\s*' . self::LABELS . '\s*[:#\-]?\s*' . self::BLOCKED . '\s*\)/iu', '', $text);
        // "IMEI: [device.imei]"
        $text = preg_replace('/' . self::LABELS . '\s*[:#\-]?\s*' . self::BLOCKED . '/iu', '', $text);
        // any other blocked placeholder
        $text = preg_replace('/' . self::BLOCKED . '/iu', '', $text);

        return self::tidy($text);
    }

    /**
     * Safety net on the final SMS text: removes anything that still looks like an IMEI or protocol.
     * A long number (14+ digits, e.g. a device named after its IMEI) is masked to its last 4 digits.
     */
    public static function clean(?string $text): string
    {
        $text = (string) $text;

        // "(IMEI: 863246060561268)" / "IMEI: 863246060561268"
        $text = preg_replace('/[ \t]*\(\s*imei\s*[:#\-]?\s*\d{6,20}\s*\)/iu', '', $text);
        $text = preg_replace('/imei\s*[:#\-]?\s*\d{6,20}/iu', '', $text);
        // "Protocol: gt06"
        $text = preg_replace('/protocol\s*[:#\-]\s*[a-z0-9_\-]+/iu', '', $text);
        // "SIM: 01958065877" / "SIM No 01958065877" / "(SIM number: ...)" - a labelled SIM number (6-20 digits)
        $text = preg_replace('/[ \t]*\(\s*sim(?:\s*(?:no|number))?\s*[:#\-]?\s*\d{6,20}\s*\)/iu', '', $text);
        $text = preg_replace('/\bsim(?:\s*(?:no|number))?\s*[:#\-]?\s*\d{6,20}/iu', '', $text);
        // bare 14-20 digit numbers (IMEI / ICCID): keep only the last 4 digits
        $text = preg_replace_callback('/(?<!\d)\d{14,20}(?!\d)/', function ($m) {
            return '****' . substr($m[0], -4);
        }, $text);

        return self::tidy($text);
    }

    private static function tidy(string $text): string
    {
        $text = preg_replace('/[ \t]{2,}/', ' ', $text);          // double spaces
        $text = preg_replace('/[ \t]+([.,;:!?)])/', '$1', $text);   // space before punctuation
        $text = preg_replace('/\(\s*\)/', '', $text);               // empty brackets
        $text = preg_replace('/,\s*,+/', ',', $text);                  // ", ," left after a removal
        $text = preg_replace('/([,;:\-])\s*$/m', '', $text);          // a separator left at a line end
        $text = preg_replace('/^[ \t]*[A-Za-z ]{2,20}:[ \t]*$/m', '', $text); // "Label:" left on its own line
        $text = preg_replace("/(\r?\n){3,}/", "\n\n", $text);       // blank lines

        return trim($text);
    }
}
