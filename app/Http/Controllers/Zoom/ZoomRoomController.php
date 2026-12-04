<?php

declare(strict_types=1);

namespace App\Http\Controllers\Zoom;

use App\Exceptions\JoinPassConflictException;
use App\Exceptions\JoinPassUnavailableException;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Member;
use App\Support\Events\EventCatalog;
use App\Support\Events\EventPublicView;
use App\Support\Site\PageMeta;
use App\Support\Zoom\JoinPassService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Site içi gömülü Zoom odası (#66, Epic #41):
 *
 * - GET  /etkinlikler/tevhidhane/{slug}/katil        : salt okunur karşılama/geri sayım/WebView/oda ekranı (ASLA hak tüketmez).
 * - POST /etkinlikler/tevhidhane/{slug}/katil/oturum : atomik tek kullanım kilidi + JIT Zoom Registrant + HS256 SDK JWT JSON.
 */
final class ZoomRoomController extends Controller
{
    public function show(string $slug, Request $request, EventCatalog $catalog, JoinPassService $passes): Response
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member && $member->hasVerifiedEmail(), 403);

        $event = $catalog->findVisibleTevhidhane($slug);
        abort_unless($event instanceof Event, 404);

        $room = $passes->roomState($event, $member, $request->userAgent());
        $view = EventPublicView::fromModel($event);

        return response(view('zoom.katil', [
            'meta' => new PageMeta(
                title: $view->title.' – Katılım Odası',
                description: 'Tevhidhâne canlı toplantı katılım ekranı.',
                canonicalPath: $view->path.'/katil',
                noindex: true,
            ),
            'event' => $view,
            'member' => $member,
            'room' => $room,
            'sessionEndpoint' => route('site.etkinlikler.tevhidhane.katil.oturum', ['slug' => $view->slug], absolute: false),
        ]));
    }

    public function store(string $slug, EventCatalog $catalog, JoinPassService $passes): JsonResponse
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member && $member->hasVerifiedEmail(), 403);

        $event = $catalog->findVisibleTevhidhane($slug);
        abort_unless($event instanceof Event, 404);

        try {
            $payload = $passes->claimAndIssueSession($event, $member);
        } catch (JoinPassConflictException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (JoinPassUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->statusCode);
        }

        return response()->json($payload->toArray(), 200);
    }
}
