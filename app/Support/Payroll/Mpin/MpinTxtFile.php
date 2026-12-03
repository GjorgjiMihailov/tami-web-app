<?php

namespace App\Support\Payroll\Mpin;

use App\Support\Payroll\MpinObvrznik;

/** Прочитана МПИН .txt датотека за редовна месечна плата. */
final readonly class MpinTxtFile
{
    /** @param  list<MpinTxtRow>  $rows */
    public function __construct(
        public int $year,
        public int $month,
        public MpinObvrznik $obvrznik,
        public string $employerTaxId,
        public int $monthFund,
        public array $rows,
    ) {}
}
