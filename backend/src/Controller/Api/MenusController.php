<?php
namespace App\Controller\Api;

use App\Controller\AppController;
use App\Service\MenuService;

class MenusController extends AppController
{
    private MenuService $menuService;

    public function initialize(): void
    {
        parent::initialize();
        $this->menuService = new MenuService();
    }

    /**
     * GET /api/menus.json
     *   ?date=YYYY-MM-DD       → 特定日
     *   ?year=YYYY&month=MM    → 月全体（カレンダー用）
     */
    public function index(): void
    {
        $date = $this->request->getQuery('date');
        $year = $this->request->getQuery('year');
        $month = $this->request->getQuery('month');

        $menus = $this->menuService->getMenus($date, $year ? (int)$year : null, $month ? (int)$month : null);
        $this->set(compact('menus'));
        $this->viewBuilder()->setOption('serialize', ['menus']);
    }

    /** POST /api/menus.json - メニュー登録（date+meal_typeでupsert） */
    public function add(): void
    {
        $data = $this->request->getData();
        $blockId = isset($data['block_id']) && $data['block_id'] !== '' ? (int)$data['block_id'] : null;
        if (!$this->ensureBlockWriteAccess($blockId)) {
            return;
        }

        $result = $this->menuService->saveMenu($data);

        $this->response = $this->response->withStatus($result['status']);
        $this->set([
            'success' => $result['success'],
            'menu' => $result['menu'],
            'errors' => $result['errors']
        ]);
        $this->viewBuilder()->setOption('serialize', ['success', 'menu', 'errors']);
    }

    /** DELETE /api/menus/:id.json */
    public function delete(int $id): void
    {
        $menu = $this->fetchTable('Menus')->get($id);
        if (!$this->ensureBlockWriteAccess($menu->block_id !== null ? (int)$menu->block_id : null)) {
            return;
        }
        $this->menuService->deleteMenu($id);
        $this->set(['success' => true]);
        $this->viewBuilder()->setOption('serialize', ['success']);
    }

    /** POST /api/menus/schedule-routine.json */
    public function scheduleRoutine(): void
    {
        $data = $this->request->getData();
        $sourceStart = (string)($data['source_start'] ?? '');
        $sourceEnd   = (string)($data['source_end']   ?? '');
        $targetStart = (string)($data['target_start'] ?? '');
        $targetEnd   = (string)($data['target_end']   ?? '');
        $cycleMonths = (int)($data['cycle_months'] ?? 2);
        $includeBirthdayMenu = (bool)($data['include_birthday_menu'] ?? true);
        $overwrite   = (bool)($data['overwrite'] ?? false);
        $blockId     = isset($data['block_id']) && $data['block_id'] !== '' ? (int)$data['block_id'] : null;
        if ($blockId === null) {
            if (!$this->ensureAdmin()) {
                return;
            }
        } elseif (!$this->ensureBlockWriteAccess($blockId)) {
            return;
        }

        $result = $this->menuService->scheduleRoutine(
            $sourceStart,
            $sourceEnd,
            $targetStart,
            $targetEnd,
            $cycleMonths,
            $includeBirthdayMenu,
            $overwrite,
            $blockId
        );

        $this->response = $this->response->withStatus($result['status'] ?? 200);
        $this->set($result);
        $this->viewBuilder()->setOption('serialize', array_keys($result));
    }

    /** POST /api/menus/copy-routine.json */
    public function copyRoutine(): void
    {
        $data = $this->request->getData();
        $sourceStart = (string)($data['source_start'] ?? '');
        $targetStart = (string)($data['target_start'] ?? '');
        $months = (int)($data['months'] ?? 2);
        $includeBirthdayMenu = (bool)($data['include_birthday_menu'] ?? true);
        $replaceExisting = (bool)($data['replace_existing'] ?? true);
        $blockId = isset($data['block_id']) && $data['block_id'] !== '' ? (int)$data['block_id'] : null;
        if ($blockId === null) {
            if (!$this->ensureAdmin()) {
                return;
            }
        } elseif (!$this->ensureBlockWriteAccess($blockId)) {
            return;
        }

        $result = $this->menuService->copyRoutine(
            $sourceStart,
            $targetStart,
            $months,
            $includeBirthdayMenu,
            $replaceExisting,
            $blockId
        );

        $this->response = $this->response->withStatus($result['status'] ?? 200);
        $this->set($result);
        $this->viewBuilder()->setOption('serialize', array_keys($result));
    }
}
