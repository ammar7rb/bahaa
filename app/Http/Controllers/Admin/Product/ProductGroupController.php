<?php

namespace App\Http\Controllers\Admin\Product;

use App\Http\Controllers\Controller;
use App\Services\ProductGroupService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Same product from several vendors: suggestions, linking, public leader and vendor overview. */
class ProductGroupController extends Controller
{
    public function index(Request $request, ProductGroupService $groups): View
    {
        $ready = $groups->available();
        $list = $ready ? DB::table('product_groups as g')
            ->leftJoin('products as leader', 'leader.id', '=', 'g.leader_product_id')
            ->select('g.*', 'leader.name as leader_name', 'leader.user_id as leader_seller_id',
                DB::raw('(SELECT COUNT(*) FROM product_group_items i WHERE i.product_group_id = g.id) as members_count'))
            ->when($request->filled('q'), fn ($q) => $q->where('g.name', 'like', '%'.$request->query('q').'%'))
            ->orderByDesc('g.needs_admin_decision')->orderByDesc('g.id')->paginate(20)->withQueryString() : null;
        $suggestions = $ready && $request->query('tab') === 'suggestions' ? $groups->suggestions() : collect();
        return view('admin-views.product.groups.index', ['ready' => $ready, 'groups' => $list, 'suggestions' => $suggestions,
            'tab' => $request->query('tab', 'groups')]);
    }

    public function show(int $group, ProductGroupService $groups): View
    {
        abort_unless($groups->available(), 404);
        $record = DB::table('product_groups')->where('id', $group)->first();
        abort_unless($record, 404);
        return view('admin-views.product.groups.show', ['group' => $record, 'members' => $groups->members($group)]);
    }

    public function store(Request $request, ProductGroupService $groups): RedirectResponse
    {
        // The review screen sends an optional free product-number box; drop it when left empty.
        $request->merge(['product_ids' => array_values(array_filter((array) $request->input('product_ids', []), fn ($id) => $id !== null && $id !== ''))]);
        $data = $request->validate(['name' => 'required|string|max:255', 'product_ids' => 'required|array|min:2', 'product_ids.*' => 'integer|min:1']);
        return $this->run(function () use ($groups, $data, $request) {
            $groupId = $groups->create($data['name'], $data['product_ids'], (int) auth('admin')->id());
            // From the product review screen the admin stays there to finish approving.
            return $request->input('return') === 'back' ? back() : redirect()->route('admin.products.groups.show', $groupId);
        }, 'تم ربط المنتجات في مجموعة واحدة. سيظهر للعملاء إعلان واحد فقط.');
    }

    public function add(Request $request, int $group, ProductGroupService $groups): RedirectResponse
    {
        $data = $request->validate(['product_id' => 'required|integer|min:1']);
        return $this->run(function () use ($groups, $group, $data) { $groups->addProduct($group, (int) $data['product_id'], (int) auth('admin')->id()); return back(); },
            'تمت إضافة المنتج للمجموعة.');
    }

    public function remove(Request $request, int $group, ProductGroupService $groups): RedirectResponse
    {
        $data = $request->validate(['product_id' => 'required|integer|min:1']);
        return $this->run(function () use ($groups, $group, $data) {
            $groups->removeProduct($group, (int) $data['product_id']);
            return DB::table('product_groups')->where('id', $group)->exists() || $request->input('return') === 'back' ? back() : redirect()->route('admin.products.groups.index');
        }, 'تم إخراج المنتج من المجموعة، وسيظهر بشكل مستقل.');
    }

    public function leader(Request $request, int $group, ProductGroupService $groups): RedirectResponse
    {
        $data = $request->validate(['product_id' => 'nullable|integer|min:1']);
        return $this->run(function () use ($groups, $group, $data) { $groups->setLeader($group, $data['product_id'] ?? null); return back(); },
            empty($data['product_id']) ? 'رجعت المجموعة للترتيب التلقائي (الباقة الأعلى ثم الأقدم انضمامًا).' : 'تم تحديد التاجر الذي يظهر إعلانه.');
    }

    public function dissolve(int $group, ProductGroupService $groups): RedirectResponse
    {
        return $this->run(function () use ($groups, $group) { $groups->dissolve($group); return redirect()->route('admin.products.groups.index'); },
            'تم فك المجموعة؛ كل منتج يظهر بشكل مستقل.');
    }

    private function run(callable $action, string $success): RedirectResponse
    {
        try {
            $response = $action();
            ToastMagic::success($success);
            return $response;
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['group' => $exception->getMessage()]);
        }
    }
}
