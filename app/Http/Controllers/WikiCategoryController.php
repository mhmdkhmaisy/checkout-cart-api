<?php

namespace App\Http\Controllers;

use App\Models\WikiCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Wiki categories (Bosses, Zones, Equipment...), managed by owners and wiki editors at /wiki/manage/categories. */
class WikiCategoryController extends Controller
{
    public function index()
    {
        $categories = WikiCategory::ordered()->withCount('pages')->get();

        return view('wiki.manage.categories', compact('categories'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        WikiCategory::create($data);

        return back()->with('success', "Added the category \"{$data['name']}\".");
    }

    public function update(Request $request, WikiCategory $category)
    {
        $category->update($this->validated($request, $category));

        return back()->with('success', "Saved \"{$category->name}\".");
    }

    public function destroy(WikiCategory $category)
    {
        $count = $category->pages()->count();
        $category->delete(); // pages keep existing, without a category

        return back()->with('success', "Deleted \"{$category->name}\"" . ($count ? "; its {$count} page(s) now have no category." : '.'));
    }

    private function validated(Request $request, ?WikiCategory $category): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'sort' => 'nullable|integer|min:0|max:65535',
        ]);
        $slug = Str::slug($data['name']) ?: 'category';
        $request->merge(['slug_check' => $slug]);
        $request->validate(['slug_check' => [Rule::unique('wiki_categories', 'slug')->ignore($category?->id)]], [
            'slug_check.unique' => 'A category with that name already exists.',
        ]);

        return array_merge($data, ['slug' => $slug, 'sort' => $data['sort'] ?? 0]);
    }
}
