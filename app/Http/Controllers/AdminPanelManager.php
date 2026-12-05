<?php

namespace App\Http\Controllers;

use App\Models\LauncherImage;
use App\Services\AdminPanelService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminPanelManager extends Controller
{
    private AdminPanelService $adminPanelService;

    public function __construct(AdminPanelService $adminPanelService)
    {
        $this->adminPanelService = $adminPanelService;
    }

    /**
     * Load the admin panel view
     *
     * @return View
     */
    public function adminPanelView()
    {
        return view('admin.admin_panel');
    }

    /**
     * Load the launcher images management view
     *
     * @return View
     */
    public function launcherImagesView()
    {
        return view('admin.launcher_images', [
            'launcherImages' => $this->adminPanelService->getLauncherImages(),
        ]);
    }

    /**
     * Handle the upload of a new launcher image
     *
     * @return RedirectResponse
     */
    public function uploadNewLauncherImage(Request $request)
    {
        $request->validate([
            // Images only (content-sniffed), max 2 MB
            'launcher_file' => 'required|file|image|mimes:png,jpg,jpeg,webp|max:2048',
            'player_name' => 'nullable|string|max:255',
        ]);

        $in_prod = $request->has('in_prod');
        $file = $request->file('launcher_file');
        $playerName = $request->input('player_name');

        $this->adminPanelService->uploadNewLauncherImage($in_prod, $file, $playerName);

        Toast::success(__('messages.admin.uploaded'));

        return back();
    }

    /**
     * Update `in_prod` status of a launcher image
     */
    public function toggleProdStatus(LauncherImage $image): JsonResponse
    {
        $image->in_prod = ! $image->in_prod;
        $image->save();

        return response()->json([
            'message' => __('messages.admin.updated'),
            'in_prod' => $image->in_prod,
        ]);
    }
}
