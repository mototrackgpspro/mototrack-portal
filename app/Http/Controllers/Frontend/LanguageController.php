<?php namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\View;

class LanguageController extends Controller
{
    public function index()
    {
        $languages = Arr::sort(settings('languages'), function ($language) {
            return $language['title'];
        });

        // MotoTrack: only English (UK) and Bengali are offered in the "Choose language" list
        $allowed = ['uk', 'bn'];

        $languages = array_filter($languages, function ($language) use ($allowed) {
            return $language['active'] && in_array($language['key'], $allowed);
        });

        return View::make('front::Languages.index', compact('languages'));
    }
}