<?php

namespace App\Http\Controllers;

use App\Models\News;
use App\Models\ShopItem;
use App\Services\NewsService;
use App\Services\ShopItemsService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Admin forms for editorial content: each text has an English and a French field side by side (#100). */
class AdminContentController extends Controller
{
    public function __construct(private readonly NewsService $news, private readonly ShopItemsService $shopItems) {}

    public function newsIndex(): View
    {
        return view('admin.news_index', ['newsList' => News::orderByDesc('created_at')->get()]);
    }

    public function newsCreate(): View
    {
        return view('admin.news_form', ['news' => new News]);
    }

    public function newsStore(Request $request): RedirectResponse
    {
        $news = $this->news->save(new News, $this->validateNews($request));

        Toast::success(__('admin.saved'));

        return redirect()->route('admin.news.edit', $news);
    }

    public function newsEdit(News $news): View
    {
        return view('admin.news_form', ['news' => $news]);
    }

    public function newsUpdate(Request $request, News $news): RedirectResponse
    {
        $this->news->save($news, $this->validateNews($request));

        Toast::success(__('admin.saved'));

        return redirect()->route('admin.news.edit', $news);
    }

    public function newsConfirmDelete(News $news): View
    {
        return view('admin.news_delete', ['news' => $news]);
    }

    public function newsDestroy(Request $request, News $news): RedirectResponse
    {
        $news->delete();
        Log::info('news.deleted', ['id' => $news->id, 'admin_id' => $request->user()?->getAuthIdentifier()]);
        Toast::success(__('admin.content.news_deleted'));

        return redirect()->route('admin.news.index');
    }

    public function shopIndex(): View
    {
        return view('admin.shop_index', ['items' => ShopItem::orderBy('name')->get()]);
    }

    public function shopEdit(ShopItem $item): View
    {
        return view('admin.shop_form', ['item' => $item]);
    }

    public function shopUpdate(Request $request, ShopItem $item): RedirectResponse
    {
        $this->shopItems->saveText($item, $request->validate([
            'name' => 'nullable|required_without:name_fr|string|max:255',
            'name_fr' => 'nullable|string|max:255',
            'description' => 'nullable|required_without:description_fr|string|max:255',
            'description_fr' => 'nullable|string|max:255',
        ]));

        Toast::success(__('admin.saved'));

        return redirect()->route('admin.shop.edit', $item);
    }

    /** @return array<string, string|null> */
    private function validateNews(Request $request): array
    {
        return $request->validate([
            'title' => 'nullable|required_without:title_fr|string|max:255',
            'title_fr' => 'nullable|string|max:255',
            'content' => 'nullable|required_without:content_fr|string|max:65535',
            'content_fr' => 'nullable|string|max:65535',
            'imgUrl' => 'required|string|max:2048',
        ]);
    }
}
