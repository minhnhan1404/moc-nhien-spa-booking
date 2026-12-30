<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ServiceCatalogController extends Controller
{
    public function index(Request $request): Response
    {
        $business = Business::query()->firstOrFail();

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $allowedStatuses = ['active', 'hidden', 'discontinued'];
        if (! in_array($status, $allowedStatuses, true)) {
            $status = '';
        }

        $categoryId = $request->query('category_id');
        $categoryFilter = is_numeric($categoryId) ? (int) $categoryId : null;

        $categories = ServiceCategory::query()
            ->where('business_id', $business->id)
            ->withCount('services')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ServiceCategory $cat): array => [
                'id' => $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'sort_order' => $cat->sort_order,
                'is_active' => $cat->is_active,
                'services_count' => (int) ($cat->services_count ?? 0),
            ])
            ->values()
            ->all();

        $services = Service::query()
            ->where('business_id', $business->id)
            ->with('category:id,name')
            ->withCount('bookings')
            ->withSum([
                'bookings as revenue_total' => fn ($q) => $q->whereIn('status', [
                    BookingStatus::Confirmed->value,
                    BookingStatus::Completed->value,
                ]),
            ], 'total_amount')
            ->when($categoryFilter !== null, fn ($q) => $q->where('category_id', $categoryFilter))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Service $svc): array => [
                'id' => $svc->id,
                'category_id' => $svc->category_id,
                'category_name' => $svc->category?->name,
                'code' => $svc->code ?? '',
                'name' => $svc->name,
                'short_description' => $svc->short_description ?? '',
                'description' => $svc->description ?? '',
                'image_url' => $svc->imageUrl(),
                'status' => $svc->status ?: ($svc->is_active ? 'active' : 'hidden'),
                'is_active' => (bool) $svc->is_active,
                'sort_order' => (int) $svc->sort_order,
                'duration_minutes' => (int) $svc->duration_minutes,
                'buffer_before_minutes' => (int) $svc->buffer_before_minutes,
                'buffer_after_minutes' => (int) $svc->buffer_after_minutes,
                'price' => (int) $svc->price,
                'surcharge_amount' => (int) ($svc->surcharge_amount ?? 0),
                'deposit_type' => $svc->deposit_type,
                'deposit_value' => (int) $svc->deposit_value,
                'terms_note' => $svc->terms_note ?? '',
                'cancellation_note' => $svc->cancellation_note ?? '',
                'allow_staff_selection' => (bool) $svc->allow_staff_selection,
                'bookings_count' => (int) ($svc->bookings_count ?? 0),
                'revenue_total' => (int) ($svc->revenue_total ?? 0),
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/Services/Index', [
            'services' => $services,
            'categories' => $categories,
            'filters' => [
                'q' => $search,
                'status' => $status,
                'category_id' => $categoryFilter ? (string) $categoryFilter : '',
            ],
            'canManage' => $request->user()?->role === UserRole::Owner,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = Business::query()->firstOrFail();
        $data = $this->validateService($request, $business->id, null);

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('services', 'public');
        }

        $data['business_id'] = $business->id;
        $data['is_active'] = $data['status'] === 'active';

        $service = Service::query()->create($data);

        return back()->with('success', "Đã thêm dịch vụ \"{$service->name}\".");
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $data = $this->validateService($request, $service->business_id, $service);

        if ($request->hasFile('image')) {
            $oldPath = $service->image_path;
            $data['image_path'] = $request->file('image')->store('services', 'public');
            if ($oldPath && ! str_starts_with($oldPath, 'https://')) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        $data['is_active'] = $data['status'] === 'active';
        $service->update($data);

        return back()->with('success', "Đã cập nhật dịch vụ \"{$service->name}\".");
    }

    public function updateStatus(Request $request, Service $service): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'hidden', 'discontinued'])],
        ]);

        $service->update([
            'status' => $validated['status'],
            'is_active' => $validated['status'] === 'active',
        ]);

        return back()->with('success', "Đã cập nhật trạng thái dịch vụ \"{$service->name}\".");
    }

    public function duplicate(Service $service): RedirectResponse
    {
        $baseCode = $service->code ?: Str::upper(Str::slug($service->name, '-'));
        $baseCode = Str::limit($baseCode, 30, '');
        $candidate = "{$baseCode}-COPY";
        $suffix = 2;

        while (Service::query()->where('business_id', $service->business_id)->where('code', $candidate)->exists()) {
            $candidate = Str::limit($baseCode, 28, '') . "-COPY{$suffix}";
            $suffix++;
        }

        $copy = $service->replicate(['created_at', 'updated_at']);
        $copy->code = $candidate;
        $copy->name = Str::limit($service->name . ' (Bản sao)', 120, '');
        $copy->status = 'hidden';
        $copy->is_active = false;
        $copy->save();

        return back()->with('success', "Đã nhân bản dịch vụ ở trạng thái tạm ẩn ({$copy->code}).");
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $business = Business::query()->firstOrFail();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'name.required' => 'Vui lòng nhập tên danh mục.',
        ]);

        $baseSlug = Str::slug($validated['name']) ?: 'danh-muc';
        $slug = $baseSlug;
        $i = 2;
        while (ServiceCategory::query()->where('business_id', $business->id)->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$i}";
            $i++;
        }

        ServiceCategory::query()->create([
            'business_id' => $business->id,
            'name' => $validated['name'],
            'slug' => $slug,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => true,
        ]);

        return back()->with('success', "Đã thêm danh mục \"{$validated['name']}\".");
    }

    public function updateCategory(Request $request, ServiceCategory $category): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'name.required' => 'Vui lòng nhập tên danh mục.',
        ]);

        $category->update([
            'name' => $validated['name'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return back()->with('success', "Đã cập nhật danh mục \"{$category->name}\".");
    }

    public function toggleCategory(ServiceCategory $category): RedirectResponse
    {
        $category->update(['is_active' => ! $category->is_active]);

        return back()->with('success', "Đã cập nhật trạng thái danh mục \"{$category->name}\".");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateService(Request $request, int $businessId, ?Service $service): array
    {
        $rawCode = $request->input('code');
        $normalizedCode = is_string($rawCode) && trim($rawCode) !== ''
            ? Str::upper(trim($rawCode))
            : null;

        $request->merge([
            'code' => $normalizedCode,
            'category_id' => $request->input('category_id') === '' ? null : $request->input('category_id'),
            'surcharge_amount' => $request->input('surcharge_amount') === '' || $request->input('surcharge_amount') === null ? 0 : $request->input('surcharge_amount'),
            'buffer_before_minutes' => $request->input('buffer_before_minutes') === '' || $request->input('buffer_before_minutes') === null ? 0 : $request->input('buffer_before_minutes'),
            'buffer_after_minutes' => $request->input('buffer_after_minutes') === '' || $request->input('buffer_after_minutes') === null ? 0 : $request->input('buffer_after_minutes'),
            'sort_order' => $request->input('sort_order') === '' || $request->input('sort_order') === null ? 0 : $request->input('sort_order'),
        ]);

        $maxTotal = max(0, (int) $request->input('price', 0) + (int) $request->input('surcharge_amount', 0));
        $depositType = (string) $request->input('deposit_type', 'fixed');
        $depositRules = ['required', 'integer', 'min:0'];
        if ($depositType === 'percent') {
            $depositRules[] = 'max:100';
        } else {
            $depositRules[] = "max:{$maxTotal}";
        }

        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', Rule::exists('service_categories', 'id')->where('business_id', $businessId)],
            'code' => [
                'nullable',
                'string',
                'max:40',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('services', 'code')->where('business_id', $businessId)->ignore($service?->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'short_description' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:360'],
            'buffer_before_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'buffer_after_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'price' => ['required', 'integer', 'min:0'],
            'surcharge_amount' => ['required', 'integer', 'min:0'],
            'deposit_type' => ['required', Rule::in(['fixed', 'percent'])],
            'deposit_value' => $depositRules,
            'status' => ['required', Rule::in(['active', 'hidden', 'discontinued'])],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'terms_note' => ['nullable', 'string', 'max:1000'],
            'cancellation_note' => ['nullable', 'string', 'max:1000'],
            'allow_staff_selection' => ['sometimes', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'name.required' => 'Vui lòng nhập tên dịch vụ.',
            'code.regex' => 'Mã dịch vụ chỉ gồm chữ hoa, số, dấu _ hoặc -.',
            'code.unique' => 'Mã dịch vụ đã tồn tại.',
            'deposit_value.max' => $depositType === 'percent'
                ? 'Phần trăm đặt cọc không được vượt quá 100%.'
                : 'Tiền đặt cọc không được lớn hơn giá dịch vụ + phụ phí.',
            'image.image' => 'Tệp tải lên phải là hình ảnh hợp lệ (JPG, PNG, WEBP).',
            'image.mimes' => 'Chỉ hỗ trợ ảnh JPG, JPEG, PNG hoặc WEBP.',
            'image.max' => 'Ảnh dịch vụ tối đa 2MB.',
        ]);

        unset($validated['image']);
        $validated['allow_staff_selection'] = (bool) ($validated['allow_staff_selection'] ?? true);

        return $validated;
    }
}
