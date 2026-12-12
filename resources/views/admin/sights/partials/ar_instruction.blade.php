<div class="mb-3">
    <label class="mb-2" for="arInstruction">Инструкция для AR</label>
    <textarea class="form-control" id="arInstruction" name="ar_instruction" rows="3"
              aria-describedby="arInstructionHelp">{{ old('ar_instruction', $sight->ar_instruction ?? '') }}</textarea>
    <div class="form-text" id="arInstructionHelp">Оставь поле пустым, чтобы в AR-квесте показывалась стандартная инструкция.</div>
</div>
