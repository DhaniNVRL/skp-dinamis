<datalist id="operational-surveyor-options">
    @foreach ($surveyorOptions as $surveyorOption)
        <option value="{{ $surveyorOption['value'] }}" label="{{ $surveyorOption['username'] }}"></option>
    @endforeach
</datalist>
