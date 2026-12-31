@props(['condicoesParticipacao', 'mostrarLegenda' => true])

<fieldset class="mb-3">
    <legend class="{{ $mostrarLegenda ? 'h5' : 'visually-hidden' }}">Condições de participação</legend>

    <input type="hidden" name="versao_termos" value="{{ $condicoesParticipacao['versao_termos'] }}">
    <input type="hidden" name="versao_normas" value="{{ $condicoesParticipacao['versao_normas'] }}">
    <input type="hidden" name="idade_minima" value="{{ $condicoesParticipacao['idade_minima'] }}">

    @if ($errors->hasAny(['versao_termos', 'versao_normas', 'idade_minima']))
        <div class="alert alert-danger" role="alert">
            As condições de participação foram alteradas. Consulta-as novamente.
        </div>
    @endif

    <div class="form-check">
        <input
            id="aceitou-termos-e-normas"
            class="form-check-input @error('aceitou_termos_e_normas') is-invalid @enderror"
            type="checkbox"
            name="aceitou_termos_e_normas"
            value="1"
            aria-describedby="erro-aceitou-termos-e-normas"
            required
            @error('aceitou_termos_e_normas') aria-invalid="true" @enderror
        >
        <label class="form-check-label" for="aceitou-termos-e-normas">
            Li e aceito os <a href="{{ route('legal.termos-e-condicoes') }}" target="_blank" rel="noopener noreferrer">Termos e condições</a> (v{{ $condicoesParticipacao['versao_termos'] }})
            e as <a href="{{ route('legal.normas-da-comunidade') }}" target="_blank" rel="noopener noreferrer">Normas da comunidade</a> (v{{ $condicoesParticipacao['versao_normas'] }}).
            <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <div id="erro-aceitou-termos-e-normas" class="invalid-feedback @error('aceitou_termos_e_normas') d-block @enderror" aria-live="polite">
            @error('aceitou_termos_e_normas') {{ $message }} @enderror
        </div>
    </div>

    <div class="form-check mt-2">
        <input
            id="confirmou-idade-minima"
            class="form-check-input @error('confirmou_idade_minima') is-invalid @enderror"
            type="checkbox"
            name="confirmou_idade_minima"
            value="1"
            aria-describedby="erro-confirmou-idade-minima"
            required
            @error('confirmou_idade_minima') aria-invalid="true" @enderror
        >
        <label class="form-check-label" for="confirmou-idade-minima">
            Confirmo que tenho, pelo menos, {{ $condicoesParticipacao['idade_minima'] }} anos e, quando exigido, a autorização do meu representante legal.
            <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <div id="erro-confirmou-idade-minima" class="invalid-feedback @error('confirmou_idade_minima') d-block @enderror" aria-live="polite">
            @error('confirmou_idade_minima') {{ $message }} @enderror
        </div>
    </div>

    <p class="small text-muted mt-3 mb-0">
        Consulta a <a href="{{ route('legal.politica-de-privacidade') }}" target="_blank" rel="noopener noreferrer">Política de privacidade</a>
        para saberes como são tratados os teus dados pessoais.
    </p>
</fieldset>
