<div>
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-bold text-gray-800">Вработени — {{ $company->name }}</h1>
        @can('create', \App\Models\Employee::class)
            <div class="flex items-center gap-4">
                <a href="{{ route('employees.import', $company) }}" class="text-brand hover:underline text-sm">Увези од МПИН .txt</a>
                <a href="{{ route('employees.create', $company) }}" class="text-brand hover:underline text-sm">Нов вработен</a>
            </div>
        @endcan
    </div>

    @if (session('status'))
        <p class="text-sm text-green-700 mb-3">{{ session('status') }}</p>
    @endif

    <label class="flex items-center gap-2 mb-4 text-sm text-gray-600">
        <input type="checkbox" wire:model.live="showTerminated" class="rounded border-gray-300">
        Прикажи ги и исклучените
    </label>

    <x-card padding="p-0" class="overflow-hidden">
    <table class="min-w-full divide-y divide-gray-200">
        <thead>
            <tr class="text-left text-sm text-gray-500 bg-gray-50">
                <th class="py-1 px-3">Име и презиме</th>
                <th class="py-1 px-3">ЕМБГ</th>
                <th class="py-1 px-3">Вработен од</th>
                <th class="py-1 px-3">Плата</th>
                <th class="py-1 px-3">Статус</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($rows as $row)
                <tr class="text-sm hover:bg-orange-50">
                    <td class="py-1 px-3">
                        <a href="{{ route('employees.edit', [$company, $row['employee']]) }}" class="text-brand hover:underline font-medium">{{ $row['employee']->full_name }}</a>
                    </td>
                    <td class="py-1 px-3">{{ $row['employee']->embg }}</td>
                    <td class="py-1 px-3">{{ $row['employee']->employed_on?->format('d.m.Y') }}</td>
                    <td class="py-1 px-3">
                        @if ($row['salary'])
                            {{ number_format($row['salary']->amount, 0, ',', '.') }}
                            <span class="text-gray-400">{{ $row['salary']->basis === 'gross' ? 'бруто' : 'нето' }}</span>
                            @if ($row['salary']->effective_from->year < $year)
                                <span class="text-xs font-medium text-gray-500 bg-gray-100 rounded-full px-2 py-0.5">Запис од {{ $row['salary']->effective_from->year }}</span>
                            @endif
                        @else
                            <span class="text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="py-1 px-3">
                        @if ($row['active'])
                            <span class="text-gray-500">Активен</span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2 text-xs text-gray-600">Исклучен</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-4 px-3 text-gray-500">Нема внесени вработени.</td></tr>
            @endforelse
        </tbody>
    </table>
    </x-card>
</div>
