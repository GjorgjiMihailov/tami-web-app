<div>
    <h1 class="text-2xl font-bold text-gray-800 mb-4">Увоз од МПИН .txt — {{ $company->name }}</h1>

    <x-card class="mb-6">
        <p class="text-sm text-gray-600 mb-3">
            Прикачете ја МПИН .txt датотеката од последната плата во стариот софтвер. Прво се прикажува преглед;
            ништо не се зачувува пред да потврдите. Веќе внесените вработени не се менуваат.
            Изберете ја завршната датотека (онаа што има и пар .crp), често со „_1“ на крајот од името.
        </p>

        <form wire:submit="readFile" class="flex flex-wrap items-end gap-3">
            <div>
                <x-input-label for="importFile" value="Датотека (.txt)" />
                <input type="file" id="importFile" wire:model="importFile" accept=".txt" class="text-sm">
                @error('importFile') <span class="text-red-600 text-sm block">{{ $message }}</span> @enderror
            </div>
            <x-primary-button type="submit">Прикажи преглед</x-primary-button>
        </form>
    </x-card>

    @if ($file)
        <p class="text-sm text-gray-700 mb-1">
            Плата за {{ $file->month }}/{{ $file->year }} во датотеката. Платите се запишуваат како бруто и важат од тој месец.
        </p>
        <p class="text-sm text-gray-500 mb-3">
            Внесете го вистинскиот датум во „Вработен од“. Минатиот труд не се додава врз увезениот износ.
        </p>

        @if ($obvrznikWarning)
            <p class="text-sm text-amber-700 mb-3">{{ $obvrznikWarning }}</p>
        @endif

        <x-card padding="p-0" class="overflow-x-auto mb-4">
            <table class="min-w-full divide-y divide-gray-200">
                <thead>
                    <tr class="text-left text-sm text-gray-500 bg-gray-50">
                        <th class="py-1 px-3">Увези</th>
                        <th class="py-1 px-3">Име и презиме</th>
                        <th class="py-1 px-3">ЕМБГ</th>
                        <th class="py-1 px-3">Бруто</th>
                        <th class="py-1 px-3 text-right">Нето од датотеката</th>
                        <th class="py-1 px-3 text-right">Нето во Тами</th>
                        <th class="py-1 px-3">Вработен од</th>
                        <th class="py-1 px-3">Забелешка</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($rows as $row)
                        <tr class="text-sm hover:bg-orange-50" wire:key="employee-{{ $loop->index }}">
                            <td class="py-1 px-3">
                                @if ($row['editable'])
                                    <input type="checkbox" wire:model="choices.{{ $row['embg'] }}.include" class="rounded border-gray-300">
                                @else
                                    <input type="checkbox" disabled class="rounded border-gray-300 opacity-40">
                                @endif
                            </td>
                            <td class="py-1 px-3">{{ $row['first_name'] }} {{ $row['last_name'] }}</td>
                            <td class="py-1 px-3">{{ $row['embg'] }}</td>
                            <td class="py-1 px-3">
                                @if ($row['editable'])
                                    <input type="text" inputmode="decimal" wire:model.live.debounce.600ms="choices.{{ $row['embg'] }}.gross"
                                        class="w-28 text-sm py-0.5 border-gray-300 rounded-md">
                                    @error('choices.'.$row['embg'].'.gross') <span class="text-red-600 text-xs block">{{ $message }}</span> @enderror
                                @else
                                    {{ $row['gross'] ?: '—' }}
                                @endif
                            </td>
                            <td class="py-1 px-3 text-right">{{ $row['file_net'] > 0 ? number_format($row['file_net'], 0, ',', '.') : '—' }}</td>
                            <td class="py-1 px-3 text-right">{{ $row['tami_net'] !== null ? number_format($row['tami_net'], 0, ',', '.') : '—' }}</td>
                            <td class="py-1 px-3">
                                @if ($row['editable'])
                                    <input type="date" wire:model="choices.{{ $row['embg'] }}.employed_on"
                                        class="text-sm py-0.5 border-gray-300 rounded-md">
                                    @error('choices.'.$row['embg'].'.employed_on') <span class="text-red-600 text-xs block">{{ $message }}</span> @enderror
                                @else
                                    —
                                @endif
                            </td>
                            <td class="py-1 px-3">
                                @if ($row['blocked'])
                                    <span class="text-red-600">{{ $row['blocked'] }}</span>
                                @endif
                                @foreach ($row['notes'] as $note)
                                    <span class="text-amber-700 block">{{ $note }}</span>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-card>

        @error('confirm') <p class="text-red-600 text-sm mb-2">{{ $message }}</p> @enderror
        <x-primary-button type="button" wire:click="confirmImport" wire:loading.attr="disabled">Увези вработени</x-primary-button>
    @endif
</div>
