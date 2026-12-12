<div class="mb-3">
    <label class="mb-2" for="task2Text">Вопрос 2</label>
    <textarea class="form-control mb-2" id="task2Text" name="task2_text" rows="3">{{ old('task2_text', $question2[0]['text'] ?? '') }}</textarea>
    @php($question2Image = old('task2_image', $question2[0]['image'] ?? ''))
    @if(filled($question2Image))
        <p><img src="{{ str_starts_with($question2Image, 'http') ? $question2Image : '/img' . $question2Image }}"
                id="task2_img" class="mb-2 border border-1" alt="No image" width="300"></p>
    @endif
    <input class="form-control mb-2" type="text" id="task2_input" name="task2_image"
           value="{{ $question2Image }}" placeholder="Ссылка на изображение">
</div>
