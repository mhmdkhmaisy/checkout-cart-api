<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WikiImport;
use App\Services\Wiki\WikiDiff;
use App\Services\Wiki\WikiImporter;
use App\Services\Wiki\WikiUpkeep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Owner review of wiki data imports: list, what publishing one would change, publish (or roll back to an older
 * one), and discard drafts.
 */
class WikiImportController extends Controller
{
    // Rows shown per added/removed/changed list on the review page; the counts are always complete.
    private const SHOW = 300;

    public function index()
    {
        $imports = WikiImport::newestFirst()->with('publisher')->paginate(20);
        $published = WikiImport::published();

        return view('admin.wiki.imports.index', compact('imports', 'published'));
    }

    public function show(WikiImport $import, WikiDiff $diff, WikiUpkeep $upkeep)
    {
        $published = WikiImport::published();
        $isPublished = $published && $published->id === $import->id;
        $changes = $isPublished ? null : $diff->compare($published?->id, $import->id);
        // Pages that would show "no longer in the game", and the stub pages publishing could create.
        $affected = $changes ? $upkeep->pagesUsing(array_keys($changes['npcs']['removed']), array_keys($changes['items']['removed'])) : collect();
        $stubs = $isPublished ? null : $upkeep->stubCandidates($import, $published?->id);

        return view('admin.wiki.imports.show', [
            'import' => $import,
            'published' => $published,
            'isPublished' => $isPublished,
            'changes' => $changes,
            'summary' => $changes ? WikiDiff::summary($changes) : null,
            'show' => self::SHOW,
            'affected' => $affected,
            'stubs' => $stubs,
        ]);
    }

    public function publish(Request $request, WikiImport $import, WikiImporter $importer)
    {
        if ($import->status === WikiImport::PUBLISHED) {
            return back()->with('error', "Import #{$import->id} is already published.");
        }

        $rollback = $import->status === WikiImport::SUPERSEDED;
        $report = $importer->publish($import, $request->user(), $request->boolean('stubs'));

        $message = $rollback ? "Rolled back: import #{$import->id} is published again." : "Import #{$import->id} is published.";
        if ($report['renamed']) {
            $message .= " {$report['renamed']} page " . ($report['renamed'] === 1 ? 'title' : 'titles') . " followed the game's new names.";
        }
        if ($report['stubs']) {
            $message .= " {$report['stubs']} draft stub " . ($report['stubs'] === 1 ? 'page' : 'pages') . ' created.';
        }

        return redirect()->route('admin.wiki.imports.index')->with('success', $message);
    }

    public function destroy(Request $request, WikiImport $import)
    {
        if ($import->status !== WikiImport::DRAFT) {
            return back()->with('error', 'Only drafts can be discarded.');
        }

        $id = $import->id;
        $import->delete(); // data rows go with it (cascade)
        Log::info('Wiki data import discarded', ['import_id' => $id, 'by' => $request->user()?->username]);

        return redirect()->route('admin.wiki.imports.index')->with('success', "Draft import #$id discarded.");
    }
}
