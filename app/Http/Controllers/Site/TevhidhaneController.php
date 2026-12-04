<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Member;
use App\Support\Events\EventCatalog;
use App\Support\Events\EventPages;
use App\Support\Members\MemberSession;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Tevhidhâne etkinlikleri (#65, Epic #41):
 * - GET /etkinlikler/tevhidhane: giriş yapmamış ziyaretçiye tanıtım kartı + giriş/kayıt kapısı,
 *   e-postasını doğrulamamış üyeye doğrulama hatırlatması, doğrulanmış üyeye Tevhidhâne etkinlik listesi.
 * - GET /etkinlikler/tevhidhane/{slug}: yalnızca giriş yapmış ve e-postasını doğrulamış üyeler (no-store, noindex).
 */
final class TevhidhaneController extends Controller
{
    public function index(Request $request, EventPages $pages, MemberSession $sessions): Response
    {
        $member = Auth::guard('member')->user();

        if (! $member instanceof Member) {
            return response($pages->tevhidhaneGuest());
        }

        if (! $sessions->isUsable($request, $member)) {
            $sessions->logout($request);

            return response($pages->tevhidhaneGuest());
        }

        if (! $member->hasVerifiedEmail()) {
            return response($pages->tevhidhaneUnverified($member));
        }

        return response($pages->tevhidhaneIndex($member));
    }

    public function show(string $slug, EventCatalog $catalog, EventPages $pages): Response
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member && $member->hasVerifiedEmail(), 403);

        $event = $catalog->findVisibleTevhidhane($slug);
        abort_unless($event instanceof Event, 404);

        return response($pages->tevhidhaneShow($event, $member));
    }
}
