<?php

namespace App\Support\Payroll\Mpin;

/** Еден ред на работник од МПИН .txt, само колоните што ги презема увозот. */
final readonly class MpinTxtRow
{
    public function __construct(
        public string $embg,
        public string $lastName,
        public string $firstName,
        public string $healthAreaCode,
        public string $municipalityCode,
        public int $hours,
        public float $gross,
        public float $net,
        public string $insuranceTypeCode,
        public string $exemptionCode,
        public string $movementCode,
        public string $bankAccount,
        public ?int $hiredDay,
        public ?int $terminatedDay,
    ) {}
}
