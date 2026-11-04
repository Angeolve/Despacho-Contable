@php
    $pending = fn ($value) => $value === null ? 'Pendiente' : ($value ? 'Sí' : 'No');
    $amount = fn ($value) => $value === null ? 'Pendiente' : '$'.$value.' MXN';
@endphp
<p class="fiscal-intro">Revisa todos los datos. Finalizar solo dejará lista la captura para un cálculo posterior; no realiza operaciones fiscales.</p>
<section class="fiscal-review"><h3>Información general <a href="{{ route('fiscal-captures.edit', [$capture->id, 1]) }}">Corregir</a></h3><dl>
    <div><dt>Ejercicio fiscal</dt><dd>{{ $capture->fiscal_year }}</dd></div><div><dt>Institución</dt><dd>{{ \App\Support\FiscalCaptureForm::INSTITUTIONS[$capture->institution_type] ?? 'Pendiente' }}</dd></div><div><dt>Patrones</dt><dd>{{ $capture->employer_count ?? 'Pendiente' }}</dd></div><div><dt>Alcance confirmado</dt><dd>{{ $pending($capture->scope_confirmed) }}</dd></div>
</dl></section>
<section class="fiscal-review"><h3>Situación laboral <a href="{{ route('fiscal-captures.edit', [$capture->id, 2]) }}">Corregir</a></h3><dl>
    <div><dt>Trabajó todo el año</dt><dd>{{ $pending($capture->worked_full_year) }}</dd></div><div><dt>Patrones simultáneos</dt><dd>{{ $pending($capture->simultaneous_employers) }}</dd></div><div><dt>Cambio de empleo</dt><dd>{{ $pending($capture->changed_employment) }}</dd></div>
</dl></section>
<section class="fiscal-review"><h3>Ingresos y retenciones <span><a href="{{ route('fiscal-captures.edit', [$capture->id, 3]) }}">Corregir ingresos</a> · <a href="{{ route('fiscal-captures.edit', [$capture->id, 4]) }}">Corregir retenciones</a></span></h3>
    @forelse ($capture->employers as $employer)<h4>Patrón {{ $employer->position }}@if ($employer->label) · {{ $employer->label }}@endif</h4><dl>
        <div><dt>Ingresos gravados</dt><dd>{{ $amount($employer->taxable_income) }}</dd></div><div><dt>Ingresos exentos</dt><dd>{{ $amount($employer->exempt_income) }}</dd></div>
        <div><dt>ISR retenido</dt><dd>{{ $employer->isr_state === 'unknown' ? 'Desconocido' : $amount($employer->isr_withheld) }}</dd></div><div><dt>Subsidio para el empleo</dt><dd>{{ match ($employer->subsidy_state) { 'unknown' => 'Desconocido', 'not_applicable' => 'No aplica', default => $amount($employer->employment_subsidy) } }}</dd></div>
    </dl>@empty<p>Patrones pendientes de registrar.</p>@endforelse
</section>
<section class="fiscal-review"><h3>Deducciones personales <a href="{{ route('fiscal-captures.edit', [$capture->id, 5]) }}">Corregir</a></h3><p>¿Tuvo deducciones? {{ $pending($capture->has_deductions) }}</p>
    @foreach ($capture->deductions as $deduction)<div class="fiscal-review-deduction"><strong>{{ $categories[$deduction->category] }}</strong><span>{{ $amount($deduction->amount) }}</span>
        @if ($deduction->category === 'tuition')<p>Nivel: {{ $deduction->education_level ?? 'Pendiente' }}@if ($deduction->beneficiary_reference) · {{ $deduction->beneficiary_reference }}@endif</p>@endif
    </div>@endforeach
</section>
