<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\OwnerSupport;
use Illuminate\Http\Request;

class OwnerSupportController
{
    public function start(Request $request, int $id, OwnerSupport $support)
    {
        $data = $request->validate(['reason' => 'required|string|min:10|max:500', 'target_id' => 'nullable|integer|min:1']);
        $url = $support->start($request, $request->user(PlatformOidcController::guard($request)), Tenant::findOrFail($id), $data['reason'],
            isset($data['target_id']) ? (int) $data['target_id'] : null);
        return redirect($url);
    }

    public function stop(Request $request, OwnerSupport $support)
    {
        $support->stop($request);
        return redirect()->route('clubunio.platform.index');
    }
}
