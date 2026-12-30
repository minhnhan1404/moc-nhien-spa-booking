<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\URL;

class NewsletterController extends Controller
{
    public function show(User $user): View
    {
        $brandName = Business::query()->value('name') ?: 'Mộc Nhiên Spa';
        $confirmUrl = URL::signedRoute('newsletter.unsubscribe.store', ['user' => $user->id]);

        // Intentionally omit user name/email to protect privacy on signed link preview.
        return view('newsletter.unsubscribe', [
            'brandName' => $brandName,
            'unsubscribed' => false,
            'confirmUrl' => $confirmUrl,
        ]);
    }

    public function store(User $user): View
    {
        $brandName = Business::query()->value('name') ?: 'Mộc Nhiên Spa';

        $user->marketing_opt_in = false;
        $user->marketing_unsubscribed_at_utc = CarbonImmutable::now('UTC');
        $user->save();

        return view('newsletter.unsubscribe', [
            'brandName' => $brandName,
            'unsubscribed' => true,
            'confirmUrl' => null,
        ]);
    }
}
