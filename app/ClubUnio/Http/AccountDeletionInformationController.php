<?php
namespace App\ClubUnio\Http;
use Illuminate\Http\Request;
final class AccountDeletionInformationController
{
    public function __invoke(Request $request, ?string $locale = null)
    {
        $locale ??= config('clubunio-languages.default','de');
        abort_unless(array_key_exists($locale,config('clubunio-languages.enabled',[])),404);
        return response()->view('clubunio.account-deletion',['locale'=>$locale]);
    }
}
