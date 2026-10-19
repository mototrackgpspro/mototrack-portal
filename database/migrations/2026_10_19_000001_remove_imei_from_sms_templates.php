<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tobuli\Helpers\SMS\CustomerSmsText;

/**
 * MotoTrack: customer SMS must not contain the tracker IMEI, protocol or SIM number.
 * Removes those placeholders from every stored SMS template (the default "Device expiration" /
 * "Device expired" templates contained "(IMEI: [device.imei])").
 * The SMS builder also strips them at send time, so this only keeps the templates tidy.
 */
class RemoveImeiFromSmsTemplates extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('sms_templates')) {
            return;
        }

        foreach (DB::table('sms_templates')->get(['id', 'title', 'note']) as $template) {
            if (!preg_match('/' . CustomerSmsText::BLOCKED . '/i', $template->title . ' ' . $template->note)) {
                continue; // nothing confidential in this template
            }

            $title = CustomerSmsText::cleanTemplate($template->title);
            $note  = CustomerSmsText::cleanTemplate($template->note);

            if ($title !== (string) $template->title || $note !== (string) $template->note) {
                DB::table('sms_templates')->where('id', $template->id)->update([
                    'title' => $title,
                    'note'  => $note,
                ]);
            }
        }
    }

    public function down()
    {
        // not reversible on purpose: the IMEI must not be put back into customer SMS
    }
}
