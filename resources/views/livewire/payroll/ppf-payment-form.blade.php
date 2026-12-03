<div>
    <a href="{{ route('ppf-payments.index', $company) }}" class="text-sm text-brand hover:underline">← Исплати на физички лица</a>
    <h1 class="text-2xl font-bold text-gray-800 mt-1 mb-1">
        {{ $payment ? 'Исплата на физичко лице' : 'Нова исплата на физичко лице' }} — {{ $company->name }}
    </h1>
    <p class="text-sm text-gray-500 mb-4">Пресметка бр. {{ $calculation->number }} од {{ \App\Support\Format::date($calculation->period_date) }}</p>

    @if ($savedNotice !== '')
        <div class="mb-4 p-3 rounded bg-green-50 text-green-700 text-sm">{{ $savedNotice }}</div>
    @endif

    <form wire:submit="save">
        <x-card class="mb-6">
            <h2 class="font-semibold text-gray-700 mb-3">Примател</h2>
            <div class="grid gap-3 md:grid-cols-3">
                <div class="md:col-span-3">
                    <x-input-label for="payeeId" value="Постоен примател" />
                    <select id="payeeId" wire:model.live="payeeId" class="border-gray-300 rounded-md text-sm w-full md:w-1/2">
                        <option value="">— нов примател —</option>
                        @foreach ($payees as $payee)
                            <option value="{{ $payee->id }}">{{ $payee->fullName() }} ({{ $payee->embg }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="name" value="Име" />
                    <x-text-input id="name" wire:model="name" class="w-full" />
                    @error('name') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div>
                    <x-input-label for="surname" value="Презиме" />
                    <x-text-input id="surname" wire:model="surname" class="w-full" />
                    @error('surname') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div>
                    <x-input-label for="embg" value="ЕМБГ" />
                    <x-text-input id="embg" wire:model="embg" class="w-full" />
                    @error('embg') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div>
                    <x-input-label for="municipalityCode" value="Општина" />
                    <select id="municipalityCode" wire:model="municipalityCode" class="border-gray-300 rounded-md text-sm w-full">
                        <option value="">—</option>
                        @foreach ($municipalities as $code)
                            <option value="{{ $code->code }}">{{ $code->name }}</option>
                        @endforeach
                    </select>
                    @error('municipalityCode') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div>
                    <x-input-label for="bankAccount" value="Трансакциска сметка" />
                    <x-text-input id="bankAccount" wire:model="bankAccount" class="w-full" />
                    @error('bankAccount') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
            </div>
        </x-card>

        <x-card class="mb-6">
            <h2 class="font-semibold text-gray-700 mb-3">Исплата</h2>
            <div class="grid gap-3 md:grid-cols-3">
                <div>
                    <x-input-label for="paymentDate" value="Датум на исплата" />
                    <x-text-input id="paymentDate" type="date" wire:model.live="paymentDate" class="w-full" />
                    @error('paymentDate') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div class="md:col-span-2">
                    <x-input-label for="typeCode" value="Вид на приход" />
                    <select id="typeCode" wire:model.live="typeCode" class="border-gray-300 rounded-md text-sm w-full">
                        <option value="">—</option>
                        @foreach ($types as $type)
                            <option value="{{ $type['code'] }}">{{ $type['code'] }} — {{ $type['name'] }}</option>
                        @endforeach
                    </select>
                    @error('typeCode') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div class="md:col-span-3">
                    <x-input-label for="subtypeCode" value="Подвид на приход" />
                    <select id="subtypeCode" wire:model="subtypeCode" class="border-gray-300 rounded-md text-sm w-full">
                        <option value="">—</option>
                        @foreach ($subtypes as $subtype)
                            <option value="{{ $subtype['code'] }}">{{ $subtype['code'] }} — {{ \Illuminate\Support\Str::limit($subtype['name'], 140) }}</option>
                        @endforeach
                    </select>
                    @if ($typeHasNoSubtypes)
                        <span class="text-amber-700 text-sm">Овој вид нема подвид во шифрарникот на УЈП, па XML фајл не може да се направи. Исплатата може да се зачува.</span>
                    @endif
                    @error('subtypeCode') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div>
                    <x-input-label for="paymentTypeCode" value="Начин на плаќање" />
                    <select id="paymentTypeCode" wire:model.live="paymentTypeCode" class="border-gray-300 rounded-md text-sm w-full">
                        @foreach ($paymentTypes as $type)
                            <option value="{{ $type['code'] }}">{{ $type['name'] }}</option>
                        @endforeach
                    </select>
                    @error('paymentTypeCode') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
            </div>

            <p class="text-sm text-gray-500 mt-4 mb-2">Внесете бруто или нето (цели денари) — другите полиња се пополнуваат сами. Данокот е {{ \App\Support\Ppf\PpfTax::RATE }}%.</p>
            <div class="grid gap-3 md:grid-cols-5">
                <div>
                    <x-input-label for="deductionPercent" value="Одбиток (%)" />
                    <x-text-input id="deductionPercent" inputmode="decimal" placeholder="0" wire:model.live.debounce.600ms="deductionPercent" class="w-full" />
                    @error('deductionPercent') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div>
                    <x-input-label for="gross" value="Бруто" />
                    <x-text-input id="gross" type="number" step="1" min="1" wire:model.live.debounce.600ms="gross" class="w-full" />
                    @error('gross') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div>
                    <x-input-label for="deductions" value="Одбитоци" />
                    <x-text-input id="deductions" :value="$breakdown ? number_format($breakdown['deductions'], 0, ',', '.') : ''" class="w-full bg-gray-100" readonly tabindex="-1" />
                </div>
                <div>
                    <x-input-label for="tax" value="Данок" />
                    <x-text-input id="tax" :value="$breakdown ? number_format($breakdown['tax'], 0, ',', '.') : ''" class="w-full bg-gray-100" readonly tabindex="-1" />
                </div>
                <div>
                    <x-input-label for="net" value="Нето" />
                    <x-text-input id="net" type="number" step="1" min="1" wire:model.live.debounce.600ms="net" class="w-full" />
                </div>
            </div>
            @if ($advance !== '' || $grossFree !== '')
                <p class="text-amber-700 text-sm mt-2">„Ослободен износ“ и „Аванс“ не влегуваат во пресметката — проверете ги данокот и нетото рачно.</p>
            @endif

            <details class="mt-4" wire:ignore.self>
                <summary class="text-sm text-gray-600 cursor-pointer">Дополнителни полиња (ретко потребни)</summary>
                <div class="grid gap-3 md:grid-cols-3 mt-3">
                    <div>
                        <x-input-label for="advance" value="Аванс" />
                        <x-text-input id="advance" type="number" step="1" min="0" wire:model.live.debounce.600ms="advance" class="w-full" />
                        @error('advance') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <x-input-label for="vatAmount" value="ДДВ износ (приходи од имот)" />
                        <x-text-input id="vatAmount" type="number" step="1" min="0" wire:model="vatAmount" class="w-full" />
                        @error('vatAmount') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <x-input-label for="grossFree" value="Ослободен износ" />
                        <x-text-input id="grossFree" type="number" step="1" min="0" wire:model.live.debounce.600ms="grossFree" class="w-full" />
                        @error('grossFree') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <x-input-label for="decisionNumber" value="Број на решение (странско лице)" />
                        <x-text-input id="decisionNumber" wire:model="decisionNumber" class="w-full" />
                        @error('decisionNumber') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <x-input-label for="decisionDate" value="Датум на решение" />
                        <x-text-input id="decisionDate" type="date" wire:model="decisionDate" class="w-full" />
                        @error('decisionDate') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <x-input-label for="comment" value="Коментар" />
                        <x-text-input id="comment" wire:model="comment" class="w-full" />
                        @error('comment') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                </div>
            </details>
        </x-card>

        <div class="flex gap-3">
            <x-primary-button type="submit">Зачувај</x-primary-button>
            @unless ($payment)
                <button type="button" wire:click="saveAndAddAnother" class="px-4 py-2 text-sm rounded border border-brand text-brand hover:bg-orange-50">Зачувај и додај уште една</button>
            @endunless
            <a href="{{ route('ppf-payments.index', $company) }}" class="px-4 py-2 text-sm text-gray-600 hover:underline">Откажи</a>
        </div>
    </form>
</div>
