@php
    use App\Support\FiscalCaptureForm as Form;
    $categories = Form::CATEGORIES;
    $selected = is_array($data['selected_categories'] ?? null) ? $data['selected_categories'] : [];
    $completedSteps = Form::completedSteps($capture);
@endphp
<x-layouts.client title="Calculadora fiscal">
    @vite(['resources/css/fiscal-capture.css', 'resources/js/fiscal-capture.js'])
    <div class="client-page-heading"><div><p class="client-eyebrow">Estimación preliminar · Captura manual</p><h1>Tu información fiscal</h1><p>Reúne tus datos del ejercicio {{ $capture?->fiscal_year ?? config('fiscal.fiscal_year') }}. Aquí todavía no se realizan cálculos.</p></div></div>
    <p class="fiscal-feedback" role="note">Captura anterior. Conserva su estructura y sus importes originales. Las nuevas capturas utilizan el formulario simplificado.</p>
    <section class="fiscal-progress" aria-label="Avance de la captura">
        <p>Paso {{ $step }} de 6 <span>{{ Form::STEPS[$step] }}</span></p>
        <progress max="6" value="{{ $step }}" aria-label="Paso {{ $step }} de 6"></progress>
        <ol>
            @foreach (Form::STEPS as $number => $label)
                @php($isComplete = $number !== $step && in_array($number, $completedSteps, true))
                <li @class(['is-complete' => $isComplete]) @if ($number === $step) aria-current="step" @endif>
                    @if ($capture)<a href="{{ route('fiscal-captures.edit', [$capture->id, $number]) }}"><span class="fiscal-step-marker" aria-hidden="true">{{ $isComplete ? '✓' : $number }}</span><span class="sr-only">Paso {{ $number }}{{ $isComplete ? ' completado' : '' }}: </span>{{ $label }}</a>
                    @else<span><b class="fiscal-step-marker" aria-hidden="true">{{ $number }}</b><span class="sr-only">Paso {{ $number }}: </span>{{ $label }}</span>@endif
                </li>
            @endforeach
        </ol>
    </section>
    @if (session('fiscal_message'))<p class="fiscal-feedback fiscal-feedback-success" role="status"><x-client.icon name="shield" /><span>{{ session('fiscal_message') }}</span></p>@endif
    @if ($capture?->status === 'ready')<p class="fiscal-feedback fiscal-feedback-success"><x-client.icon name="shield" /><span>Captura lista. Puedes corregirla antes del cálculo. Guardar cambios volverá a comprobar su información.</span></p>@endif
    @if ($formErrors->isNotEmpty())
        <div class="fiscal-error-summary" role="alert" tabindex="-1" data-fiscal-errors>
            <strong>Revisa estos datos antes de continuar</strong>
            <ul>@foreach ($formErrors->messages() as $key => $messages)
                <li><strong>{{ Form::errorLabel($key) }}:</strong> {{ $messages[0] }}
                    @if ($capture && preg_match('/^step_(\d+)\./', $key, $match))<a href="{{ route('fiscal-captures.edit', [$capture->id, $match[1]]) }}">Revisar paso {{ $match[1] }}</a>@endif
                </li>
            @endforeach</ul>
        </div>
    @endif
    <form class="fiscal-form" data-fiscal-form data-max-deductions="{{ config('fiscal.max_deductions') }}"
        action="{{ $capture ? route('fiscal-captures.update', [$capture->id, $step]) : route('fiscal-captures.store') }}" method="post" novalidate>
        @csrf
        @if ($capture)<input type="hidden" name="revision" value="{{ $revision }}">@endif
        <section class="fiscal-card" aria-labelledby="fiscal-step-title">
            <div class="fiscal-card-heading"><span class="client-card-icon"><x-client.icon name="{{ $step === 5 ? 'results' : ($step === 6 ? 'shield' : 'calculator') }}" /></span><div><p>Ejercicio {{ $capture?->fiscal_year ?? config('fiscal.fiscal_year') }}</p><h2 id="fiscal-step-title">{{ Form::STEPS[$step] }}</h2></div></div>
            @include('client.fiscal.steps.'.$step)
        </section>
        <aside class="fiscal-guidance"><x-client.icon name="shield" /><div><strong>Tu respaldo, a la mano</strong><p>Consulta tus recibos de nómina y acumulados anuales por pagador. Para retenciones, revisa las constancias; para deducciones, tus facturas y constancias de intereses reales. Evita sumar dos veces recibos y acumulados.</p><p>No necesitas subir documentos ni proporcionar RFC, CURP, e.firma o contraseñas. No hay conexión con el SAT.</p></div></aside>
        <div class="fiscal-actions">
            @if ($step > 1)<button type="submit" name="intent" value="previous" class="client-button fiscal-button-secondary">Anterior</button>@endif
            <button type="submit" name="intent" value="draft" class="client-button fiscal-button-secondary">Guardar borrador</button>
            <button type="submit" name="intent" value="{{ $step === 6 ? 'finalize' : 'continue' }}" class="client-button client-button-primary">{{ $step === 6 ? 'Finalizar captura' : 'Guardar y continuar' }}<x-client.icon name="arrow" /></button>
        </div>
        <p class="fiscal-hint">Guardar o finalizar la captura no realiza ni consume un cálculo. El resultado será preliminar, no una declaración oficial.</p>
    </form>
    <a href="{{ route('fiscal-captures.index') }}" class="client-text-link">Ver mis borradores <x-client.icon name="arrow" /></a>
</x-layouts.client>
