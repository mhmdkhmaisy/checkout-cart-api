<?php

namespace App\Http\Controllers;

use App\Services\Wiki\WikiData;
use App\Services\Wiki\WikiLists;
use Illuminate\Http\Request;

/**
 * Derived lists (plan section 7): built from the published import, no author. Views in both designs
 * (wiki/list*, reforged/wiki/list*), same body partials.
 */
class WikiListController extends Controller
{
    public function __construct(private WikiData $data, private WikiLists $lists)
    {
    }

    public function index()
    {
        return view('wiki.lists', [
            'import' => $this->data->import(),
            'lists' => WikiLists::LISTS,
            'slots' => $this->lists->slotCounts(),
        ]);
    }

    public function show(Request $request, string $list)
    {
        return $this->render($request, $list, null);
    }

    public function slot(Request $request, string $slot)
    {
        $value = WikiLists::slotFromParam($slot);
        abort_unless($value, 404);

        return $this->render($request, null, $value);
    }

    private function render(Request $request, ?string $name, ?string $slot)
    {
        $list = $this->lists->get(
            $name,
            $slot,
            $request->query('sort'),
            $request->query('dir'),
            max(1, (int) $request->query('page', 1)),
        );
        abort_unless($list, 404);

        return view('wiki.list', [
            'import' => $this->data->import(),
            'list' => $list,
        ]);
    }
}
