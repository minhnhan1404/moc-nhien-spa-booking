<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Business;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\StaffSchedule;
use App\Models\TimeOff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StaffScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        $business = Business::query()->firstOrFail();
        $timezone = $business->timezone ?: 'Asia/Ho_Chi_Minh';

        $staffProfiles = StaffProfile::query()
            ->where('business_id', $business->id)
            ->with(['services:id,name', 'schedules', 'user:id,name,email,role'])
            ->withCount('bookings')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (StaffProfile $st): array => [
                'id' => $st->id,
                'user_id' => $st->user_id,
                'user_label' => $st->user ? "{$st->user->name} ({$st->user->email})" : null,
                'name' => $st->name,
                'role_title' => $st->role_title ?? '',
                'phone' => $st->phone ?? '',
                'bio' => $st->bio ?? '',
                'initials' => $st->initials ?? '',
                'sort_order' => (int) $st->sort_order,
                'is_active' => (bool) $st->is_active,
                'bookings_count' => (int) ($st->bookings_count ?? 0),
                'service_ids' => $st->services->pluck('id')->values()->all(),
                'service_names' => $st->services->pluck('name')->values()->all(),
                'schedules' => $this->normalizeSchedules($st->schedules),
            ])
            ->values()
            ->all();

        $services = Service::query()
            ->where('business_id', $business->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'status'])
            ->map(fn (Service $svc): array => ['id' => $svc->id, 'name' => $svc->name, 'status' => $svc->status])
            ->values()
            ->all();

        $hoursRaw = BusinessHour::query()
            ->where('business_id', $business->id)
            ->get()
            ->keyBy('day_of_week');

        $businessHours = [];
        for ($dow = 0; $dow <= 6; $dow++) {
            $row = $hoursRaw->get($dow);
            $businessHours[] = [
                'day_of_week' => $dow,
                'is_open' => $row ? (bool) $row->is_open : true,
                'open_time' => $row?->open_time ? substr($row->open_time, 0, 5) : '08:30',
                'close_time' => $row?->close_time ? substr($row->close_time, 0, 5) : '21:00',
            ];
        }

        $timeOffs = TimeOff::query()
            ->where('business_id', $business->id)
            ->with('staffProfile:id,name')
            ->orderByDesc('start_at_utc')
            ->limit(50)
            ->get()
            ->map(fn (TimeOff $off): array => [
                'id' => $off->id,
                'staff_profile_id' => $off->staff_profile_id,
                'staff_name' => $off->staffProfile?->name,
                'start_at_local' => CarbonImmutable::instance($off->start_at_utc)->setTimezone($timezone)->format('H:i d/m/Y'),
                'end_at_local' => CarbonImmutable::instance($off->end_at_utc)->setTimezone($timezone)->format('H:i d/m/Y'),
                'reason' => $off->reason ?? '',
            ])
            ->values()
            ->all();

        $linkableUsers = User::query()
            ->whereIn('role', [UserRole::Owner->value, UserRole::Staff->value])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role'])
            ->map(fn (User $u): array => [
                'id' => $u->id,
                'label' => "{$u->name} ({$u->email} · {$u->role->value})",
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/Staff/Index', [
            'staffProfiles' => $staffProfiles,
            'services' => $services,
            'businessHours' => $businessHours,
            'timeOffs' => $timeOffs,
            'linkableUsers' => $linkableUsers,
            'canManage' => $request->user()?->role === UserRole::Owner,
            'timezone' => $timezone,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = Business::query()->firstOrFail();
        $data = $this->validateStaff($request, $business->id, null);

        $staff = StaffProfile::query()->create([
            'business_id' => $business->id,
            'user_id' => $data['user_id'],
            'name' => $data['name'],
            'role_title' => $data['role_title'],
            'phone' => $data['phone'],
            'bio' => $data['bio'],
            'initials' => $data['initials'],
            'sort_order' => $data['sort_order'],
            'is_active' => true,
        ]);

        $staff->services()->sync($data['service_ids']);

        $hours = BusinessHour::query()->where('business_id', $business->id)->get()->keyBy('day_of_week');
        for ($dow = 0; $dow <= 6; $dow++) {
            $bh = $hours->get($dow);
            StaffSchedule::query()->create([
                'staff_profile_id' => $staff->id,
                'day_of_week' => $dow,
                'is_working' => $bh ? (bool) $bh->is_open : true,
                'start_time' => $bh?->open_time ?: '08:30:00',
                'end_time' => $bh?->close_time ?: '21:00:00',
            ]);
        }

        return back()->with('success', "Đã thêm chuyên viên \"{$staff->name}\".");
    }

    public function update(Request $request, StaffProfile $staff): RedirectResponse
    {
        $data = $this->validateStaff($request, $staff->business_id, $staff);

        $staff->update([
            'user_id' => $data['user_id'],
            'name' => $data['name'],
            'role_title' => $data['role_title'],
            'phone' => $data['phone'],
            'bio' => $data['bio'],
            'initials' => $data['initials'],
            'sort_order' => $data['sort_order'],
        ]);

        $staff->services()->sync($data['service_ids']);

        return back()->with('success', "Đã cập nhật chuyên viên \"{$staff->name}\".");
    }

    public function toggle(StaffProfile $staff): RedirectResponse
    {
        $staff->update(['is_active' => ! $staff->is_active]);

        return back()->with('success', 'Đã cập nhật trạng thái làm việc của chuyên viên.');
    }

    public function updateSchedules(Request $request, StaffProfile $staff): RedirectResponse
    {
        $validated = $request->validate([
            'schedules' => ['required', 'array', 'size:7'],
            'schedules.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'schedules.*.is_working' => ['required', 'boolean'],
            'schedules.*.start_time' => ['nullable', 'date_format:H:i'],
            'schedules.*.end_time' => ['nullable', 'date_format:H:i'],
            'schedules.*.break_start_time' => ['nullable', 'date_format:H:i'],
            'schedules.*.break_end_time' => ['nullable', 'date_format:H:i'],
        ]);

        foreach ($validated['schedules'] as $item) {
            if ($item['is_working']) {
                if (empty($item['start_time']) || empty($item['end_time']) || $item['start_time'] >= $item['end_time']) {
                    return back()->withErrors(['schedules' => 'Giờ bắt đầu ca phải nhỏ hơn giờ kết thúc.']);
                }
                $hasBreakStart = ! empty($item['break_start_time']);
                $hasBreakEnd = ! empty($item['break_end_time']);
                if ($hasBreakStart !== $hasBreakEnd) {
                    return back()->withErrors(['schedules' => 'Vui lòng nhập đầy đủ cả giờ bắt đầu và kết thúc nghỉ trưa.']);
                }
                if ($hasBreakStart && ($item['break_start_time'] < $item['start_time'] || $item['break_start_time'] >= $item['break_end_time'] || $item['break_end_time'] > $item['end_time'])) {
                    return back()->withErrors(['schedules' => 'Khung nghỉ trưa phải nằm gọn trong ca làm việc.']);
                }
            }
        }

        foreach ($validated['schedules'] as $item) {
            StaffSchedule::query()->updateOrCreate(
                ['staff_profile_id' => $staff->id, 'day_of_week' => (int) $item['day_of_week']],
                [
                    'is_working' => (bool) $item['is_working'],
                    'start_time' => $item['is_working'] ? $item['start_time'] . ':00' : null,
                    'end_time' => $item['is_working'] ? $item['end_time'] . ':00' : null,
                    'break_start_time' => ($item['is_working'] && ! empty($item['break_start_time'])) ? $item['break_start_time'] . ':00' : null,
                    'break_end_time' => ($item['is_working'] && ! empty($item['break_end_time'])) ? $item['break_end_time'] . ':00' : null,
                ]
            );
        }

        return back()->with('success', "Đã cập nhật ca làm việc cho {$staff->name}.");
    }

    public function updateBusinessHours(Request $request): RedirectResponse
    {
        $business = Business::query()->firstOrFail();

        $validated = $request->validate([
            'hours' => ['required', 'array', 'size:7'],
            'hours.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'hours.*.is_open' => ['required', 'boolean'],
            'hours.*.open_time' => ['nullable', 'date_format:H:i'],
            'hours.*.close_time' => ['nullable', 'date_format:H:i'],
        ]);

        foreach ($validated['hours'] as $item) {
            if ($item['is_open'] && (empty($item['open_time']) || empty($item['close_time']) || $item['open_time'] >= $item['close_time'])) {
                return back()->withErrors(['hours' => 'Giờ mở cửa phải nhỏ hơn giờ đóng cửa.']);
            }
        }

        foreach ($validated['hours'] as $item) {
            BusinessHour::query()->updateOrCreate(
                ['business_id' => $business->id, 'day_of_week' => (int) $item['day_of_week']],
                [
                    'is_open' => (bool) $item['is_open'],
                    'open_time' => $item['is_open'] ? $item['open_time'] . ':00' : null,
                    'close_time' => $item['is_open'] ? $item['close_time'] . ':00' : null,
                ]
            );
        }

        return back()->with('success', 'Đã cập nhật giờ mở cửa cửa hàng.');
    }

    public function storeTimeOff(Request $request): RedirectResponse
    {
        $business = Business::query()->firstOrFail();
        $timezone = $business->timezone ?: 'Asia/Ho_Chi_Minh';

        $request->merge([
            'staff_profile_id' => $request->input('staff_profile_id') === '' ? null : $request->input('staff_profile_id'),
        ]);

        $validated = $request->validate([
            'staff_profile_id' => ['nullable', 'integer', Rule::exists('staff_profiles', 'id')->where('business_id', $business->id)],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'end_at.after' => 'Thời điểm kết thúc nghỉ phải sau thời điểm bắt đầu.',
        ]);

        $startAtUtc = CarbonImmutable::parse($validated['start_at'], $timezone)->utc();
        $endAtUtc = CarbonImmutable::parse($validated['end_at'], $timezone)->utc();

        $conflictCount = Booking::query()
            ->where('business_id', $business->id)
            ->when($validated['staff_profile_id'] !== null, fn ($q) => $q->where('staff_profile_id', $validated['staff_profile_id']))
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::PendingPayment->value])
            ->where('start_at_utc', '<', $endAtUtc)
            ->where('end_at_utc', '>', $startAtUtc)
            ->count();

        $timeOff = TimeOff::query()->create([
            'business_id' => $business->id,
            'staff_profile_id' => $validated['staff_profile_id'],
            'start_at_utc' => $startAtUtc,
            'end_at_utc' => $endAtUtc,
            'reason' => $validated['reason'] ?? null,
            'created_by' => $request->user()?->id,
        ]);

        if ($conflictCount > 0) {
            app(\App\Services\AdminNotificationService::class)->record(
                $business->id,
                'time_off_conflict',
                'Lịch nghỉ trùng đơn khách đã đặt',
                "Có {$conflictCount} lịch hẹn đang tồn tại trùng khoảng nghỉ mới.",
                null,
                '/admin/staff',
                "time_off_conflict:{$timeOff->id}"
            );

            return back()
                ->with('success', 'Đã thêm lịch nghỉ.')
                ->with('warning', "Lưu ý: Có {$conflictCount} lịch hẹn đang tồn tại trùng khoảng nghỉ này. Hệ thống KHÔNG tự hủy đơn, vui lòng chủ động liên hệ khách.");
        }

        return back()->with('success', 'Đã thêm lịch nghỉ.');
    }

    public function destroyTimeOff(TimeOff $timeOff): RedirectResponse
    {
        $timeOff->delete();

        return back()->with('success', 'Đã xóa lịch nghỉ.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateStaff(Request $request, int $businessId, ?StaffProfile $staff): array
    {
        $request->merge([
            'user_id' => $request->input('user_id') === '' ? null : $request->input('user_id'),
            'sort_order' => $request->input('sort_order') === '' || $request->input('sort_order') === null ? 0 : $request->input('sort_order'),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role_title' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'initials' => ['nullable', 'string', 'max:4'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer', Rule::exists('services', 'id')->where('business_id', $businessId)],
            'user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->whereIn('role', [UserRole::Owner->value, UserRole::Staff->value])),
                Rule::unique('staff_profiles', 'user_id')->where('business_id', $businessId)->ignore($staff?->id),
            ],
        ], [
            'name.required' => 'Vui lòng nhập tên chuyên viên.',
            'user_id.exists' => 'Chỉ có thể liên kết tài khoản quản trị (owner/staff).',
            'user_id.unique' => 'Tài khoản này đã được liên kết với một chuyên viên khác.',
        ]);

        $initials = trim((string) ($validated['initials'] ?? ''));
        if ($initials === '') {
            $parts = preg_split('/\s+/', trim($validated['name'])) ?: [];
            $initials = count($parts) >= 2
                ? mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[count($parts) - 1], 0, 1))
                : mb_strtoupper(mb_substr($validated['name'], 0, 2));
        }

        return [
            'name' => $validated['name'],
            'role_title' => $validated['role_title'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'bio' => $validated['bio'] ?? null,
            'initials' => Str::upper(Str::limit($initials, 4, '')),
            'sort_order' => (int) $validated['sort_order'],
            'service_ids' => array_values(array_unique(array_map('intval', $validated['service_ids'] ?? []))),
            'user_id' => $validated['user_id'] ?? null,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, StaffSchedule>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeSchedules($rows): array
    {
        $byDow = $rows->keyBy('day_of_week');
        $result = [];
        for ($dow = 0; $dow <= 6; $dow++) {
            $row = $byDow->get($dow);
            $result[] = [
                'day_of_week' => $dow,
                'is_working' => $row ? (bool) $row->is_working : true,
                'start_time' => $row?->start_time ? substr($row->start_time, 0, 5) : '08:30',
                'end_time' => $row?->end_time ? substr($row->end_time, 0, 5) : '21:00',
                'break_start_time' => $row?->break_start_time ? substr($row->break_start_time, 0, 5) : '',
                'break_end_time' => $row?->break_end_time ? substr($row->break_end_time, 0, 5) : '',
            ];
        }

        return $result;
    }
}
