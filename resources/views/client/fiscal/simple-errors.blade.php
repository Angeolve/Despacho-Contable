@if ($formErrors->isNotEmpty())
    <div class="fiscal-error-summary" role="alert" tabindex="-1" data-simple-errors>
        <strong>Revisa estos datos antes de finalizar</strong>
        <ul>@foreach ($formErrors->messages() as $field => $messages)<li><strong>{{ \App\Support\SimplifiedFiscalForm::errorLabel($field) }}:</strong> {{ $messages[0] }}</li>@endforeach</ul>
    </div>
@endif
@if (session('fiscal_message'))
    <p class="fiscal-feedback fiscal-feedback-success" role="status">{{ session('fiscal_message') }}</p>
@endif

