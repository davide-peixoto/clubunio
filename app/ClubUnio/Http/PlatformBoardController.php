<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\ProductBoard;
use App\ClubUnio\Services\ProductPlan;
use Illuminate\Http\Request;
use RuntimeException;

final class PlatformBoardController
{
    public function __invoke(Request $request, ProductPlan $plan, ProductBoard $board)
    {
        abort_unless($board->enabled() && $request->getSchemeAndHttpHost()==='https://app.clubunio.com', 404);
        $actor = $request->user(PlatformOidcController::guard($request));
        abort_unless($actor,403);
        try {
            if ($request->isMethod('post')) {
                abort_unless($request->isJson(),415);
                $input = $request->validate([
                    'op'=>['required','in:edit,create,history'],
                    'id'=>['nullable','string','regex:/^[A-Z]{2,3}-[0-9]{1,18}$/D'],
                    'rev'=>'nullable|string|max:40',
                    'values'=>'sometimes|array|max:30',
                    'resolve'=>'sometimes|array|max:10',
                ]);
                if ($input['op'] !== 'history') {
                    $input['values'] = (object) array_map(fn($v)=>$v ?? '', $input['values'] ?? []);
                    $input['resolve'] = (object) ($input['resolve'] ?? []);
                }
                $input['actor'] = 'Portal #'.$actor->getKey();
                return response()->json($board->request($input));
            }
            $data = $board->live($plan->read());
            $initial = [
                'tasks'=>array_values($data['tasks']),'project'=>$data['project'],'checked'=>$data['checked'],
                'modules'=>array_column($data['modules'],'title','id'),'chats'=>$data['chats'],
                'copy'=>trans('platform_board'),'states'=>trans('platform_product.states'),
                'url'=>route('clubunio.platform.product.board'),
            ];

            return view('clubunio.platform.board', compact('initial','actor'));
        } catch (RuntimeException $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) throw $e;
            $error = in_array($e->getMessage(),['invalid','stale']) ? $e->getMessage() : 'offline';
            $message = trans('platform_board.'.$error);
            return $request->isMethod('post')
                ? response()->json(['message'=>$message], ['invalid'=>422,'stale'=>409,'offline'=>503][$error])
                : response($message,503);
        }
    }
}
