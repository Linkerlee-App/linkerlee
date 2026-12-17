<?php

namespace App\Http\Controllers;

use App\Helpers\PermissionHelper;
use App\Http\Requests\StorePublicLinkRequest;
use App\Http\Requests\UpdatePublicLinkRequest;
use App\Models\Group;
use App\Models\Link;
use App\Models\PublicLink;
use App\Services\Seo\SeoTags;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Inertia\Inertia;
use Inertia\Response;
use Sqids\Sqids;

class PublicLinkController extends Controller
{
    public function __construct(private readonly SeoTags $seo) {}

    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        return Inertia::render('PublicLink/Index', [
            'publicLinks' => PublicLink::filterByCurrentUser()
                ->get()
                ->transform(fn (PublicLink $publicLink) => [
                    'id' => $publicLink->id,
                    'shareId' => $publicLink->share_id,
                    'link' => $publicLink->getLink(),
                    'group' => (object) [
                        'title' => $publicLink->publicLinkable->title,
                        'id' => $publicLink->publicLinkable->id,
                    ],
                ])
                ->sortBy(function (array $publicLink) {
                    return $publicLink['group']->title;
                })
                ->values()
                ->all(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePublicLinkRequest $request)
    {
        $groupId = $request->validated('groupId');

        $group = Group::filterByCurrentUser()->findOrFail($groupId);

        $publicLink = PublicLink::make();

        $publicLink->user_id = Auth::id();
        $publicLink->share_id = time();
        $publicLink->publicLinkable()->associate($group);

        $publicLink->save();

        $sqids = new Sqids(minLength: 10);

        $publicLink->share_id = $sqids->encode([$publicLink->id]);

        $publicLink->save();
    }

    /**
     * Display the specified resource.
     *
     * The share is looked up by its stored share_id rather than by decoding the Sqid:
     * decoding returns nothing for a malformed id (a 500 on `[0]`), and resolves shorter
     * aliases such as `/share/Uk` to the same row, each of which would then claim to be
     * the canonical URL.
     *
     * SeoMiddleware has already marked share/* noindex, so the metadata is not about
     * ranking: it is what Slack, Teams and Twitter print when someone pastes the link.
     * The canonical is the share page without the search query, so a filtered view is
     * not a second URL.
     */
    public function show(string $shareId): Response
    {
        $publicLink = PublicLink::where('share_id', $shareId)->first();

        if (is_null($publicLink)) {
            abort(404);
        }

        $group = $publicLink->publicLinkable;

        if (is_null($group)) {
            abort(404);
        }

        $searchString = Request::get('search') ?? '';

        $this->seo
            ->title($group->title)
            ->description('A read-only collection of links shared from Linkerlee.')
            ->canonical(route('share', $publicLink->share_id));

        return Inertia::render('PublicLink/Show', [
            'title' => $group->title,
            'links' => Inertia::scroll(fn () => $group->links()
                ->orderBy('links.created_at', 'desc')
                ->filterLinks($searchString)
                ->cursorPaginate(20)
                ->through(fn (Link $link) => [
                    'title' => $link->title,
                    'link' => $link->link,
                    'id' => $link->id,
                ])),
            'shareId' => $shareId,
            'searchString' => $searchString,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PublicLink $publicLink)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePublicLinkRequest $request, PublicLink $publicLink)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PublicLink $publicLink)
    {
        if (PermissionHelper::userIsOwnerOfModal($publicLink)) {
            $publicLink->delete();
        }
    }
}
