
@php
    /** @var \App\Models\Quest $quest */
    /** @var array $cities */
@endphp

<div class="mb-3">
    <label class="mb-2" for="questTitle">Заголовок *</label>
    <input
        id="questTitle"
        type="text"
        class="form-control"
        name="title"
        value="{{ old('title', $quest->title) }}"
        required
    >
</div>

<div class="mb-3">
    <label class="mb-2" for="questSlug">Слаг *</label>
    <input
        id="questSlug"
        type="text"
        class="form-control"
        name="slug"
        value="{{ old('slug', $quest->slug) }}"
        required
    >
</div>

<div class="mb-3">
    <label class="mb-2" for="questOrder">
        Порядковый номер
    </label>
    <input
        id="questOrder"
        type="number"
        class="form-control"
        name="order_number"
        value="{{ old('order_number', $quest->exists ? $quest->order_number : 0) }}"
    >
</div>

<div class="mb-3">
    <label class="mb-2 w-100" for="main_input">
        Изображение
    </label>

    @if($quest->image)
        <img
            id="main_img"
            src="{{ $quest->getImage() }}"
            alt=""
            class="quest-admin-image quest-admin-image-main mb-2"
        >
    @endif

    <input
        id="main_input"
        type="text"
        class="form-control"
        name="image"
        value="{{ old('image', $quest->image) }}"
    >
</div>

<div class="mb-3">
    <label class="mb-2" for="questCity">Город</label>

    <select
        id="questCity"
        class="form-select select2"
        name="city_id"
    >
        <option
            value="0"
            {{ (string) old('city_id', $quest->city_id ?? 0) === '0' ? 'selected' : '' }}
        >
            Не опубликовано
        </option>

        @foreach($cities as $cityTitle => $cityId)
            <option
                value="{{ $cityId }}"
                {{ (string) old('city_id', $quest->city_id ?? 0) === (string) $cityId ? 'selected' : '' }}
            >
                {{ $cityTitle }}
            </option>
        @endforeach
    </select>
</div>

<div class="form-check mb-3">
    <input type="hidden" name="featured" value="0">
    <input
        class="form-check-input"
        type="checkbox"
        id="questFeatured"
        name="featured"
        value="1"
        {{ old('featured', $quest->featured) ? 'checked' : '' }}
    >
    <label class="form-check-label" for="questFeatured">
        На главной
    </label>
</div>

<div class="mb-3">
    <label class="mb-2" for="questContent">
        Описание
    </label>
    <textarea
        id="questContent"
        class="form-control"
        name="content"
        rows="7">{{ old('content', $quest->content) }}</textarea>
</div>

<div class="mb-3">
    <label class="mb-2" for="questContent2">
        Описание под кнопкой
    </label>
    <textarea
        id="questContent2"
        class="form-control"
        name="content2"
        rows="7">{{ old('content2', $quest->content2) }}</textarea>
</div>

<div class="mb-3">
    <label class="mb-2" for="questFinish">
        Финиш
    </label>
    <textarea
        id="questFinish"
        class="form-control"
        name="finish"
        rows="7">{{ old('finish', $quest->finish) }}</textarea>
</div>

<div class="mb-3">
    <label class="mb-2" for="questStartPoint">
        Точка начало
    </label>
    <input
        id="questStartPoint"
        type="text"
        class="form-control"
        name="start_point"
        value="{{ old('start_point', $quest->start_point) }}"
    >
</div>

<div class="mb-3">
    <label class="mb-2" for="questEndPoint">
        Точка конец
    </label>
    <input
        id="questEndPoint"
        type="text"
        class="form-control"
        name="end_point"
        value="{{ old('end_point', $quest->end_point) }}"
    >
</div>

<div class="mb-3">
    <label class="mb-2" for="questSkips">
        Количество пропусков
    </label>
    <input
        id="questSkips"
        type="number"
        class="form-control"
        name="skips_number"
        value="{{ old('skips_number', $quest->exists ? $quest->skips_number : 3) }}"
    >
</div>

<div class="mb-3">
    <label class="mb-2" for="questHints">
        Количество подсказок
    </label>
    <input
        id="questHints"
        type="number"
        class="form-control"
        name="hints_number"
        value="{{ old('hints_number', $quest->exists ? $quest->hints_number : 3) }}"
    >
</div>

<div class="form-check mb-3">
    <input type="hidden" name="published" value="0">
    <input
        class="form-check-input"
        type="checkbox"
        id="questPublished"
        name="published"
        value="1"
        {{ old('published', $quest->published) ? 'checked' : '' }}
    >
    <label class="form-check-label" for="questPublished">
        Опубликован
    </label>
</div>

<div class="form-check mb-3">
    <input type="hidden" name="paid" value="0">
    <input
        class="form-check-input"
        type="checkbox"
        id="questPaid"
        name="paid"
        value="1"
        {{ old('paid', $quest->paid) ? 'checked' : '' }}
    >
    <label class="form-check-label" for="questPaid">
        Платный
    </label>
</div>

<hr class="my-4">

@foreach (['tour_enabled' => 'Разрешить режим экскурсии', 'hints_purchase_enabled' => 'Разрешить покупку подсказок', 'skips_purchase_enabled' => 'Разрешить покупку пропусков'] as $setting => $label)
    <div class="form-check mb-3">
        <input type="hidden" name="{{ $setting }}" value="0">
        <input class="form-check-input" type="checkbox" id="quest_{{ $setting }}" name="{{ $setting }}" value="1" {{ old($setting, $quest->{$setting}) ? 'checked' : '' }}>
        <label class="form-check-label" for="quest_{{ $setting }}">{{ $label }}</label>
    </div>
@endforeach

<hr class="my-4">

@php
    $showComingSoon = old('coming_soon', $quest->coming_soon);
@endphp
<fieldset>
    <legend class="h5 mb-3">Вопрос на финише</legend>
    <div class="mb-3">
        <label class="mb-2" for="finishQuestion">Текст вопроса *</label>
        <textarea class="form-control" id="finishQuestion" name="finish_question" rows="3"
                  required>{{ old('finish_question', $quest->finish_question) }}</textarea>
    </div>
    <div class="mb-4">
        <label class="mb-2" for="finishAnswer">Правильный ответ *</label>
        <input class="form-control" type="text" id="finishAnswer" name="finish_answer" maxlength="255"
               value="{{ old('finish_answer', $quest->finish_answer) }}" required>
    </div>
</fieldset>

<hr class="my-4">

<div class="form-check mb-4">
    <input type="hidden" name="coming_soon" value="0">
    <input
        class="form-check-input"
        type="checkbox"
        id="questComingSoon"
        name="coming_soon"
        value="1"
        data-quest-fields="comingSoonFields"
        aria-controls="comingSoonFields"
        @if($showComingSoon) checked @endif
    >
    <label class="form-check-label" for="questComingSoon">
        Скоро открытие
    </label>
</div>

<fieldset id="comingSoonFields" @unless($showComingSoon) hidden disabled @endunless>
<div class="mb-3">
    <label class="mb-2" for="comingSoonBannerIcon">
        Иконка для баннера
    </label>

    @if($quest->coming_soon_banner_icon)
        <img
            src="{{ $quest->getImage($quest->coming_soon_banner_icon) }}"
            alt=""
            class="quest-admin-image quest-admin-image-icon mb-2"
        >
    @endif

    <input
        id="comingSoonBannerIcon"
        type="text"
        class="form-control"
        name="coming_soon_banner_icon"
        value="{{ old('coming_soon_banner_icon', $quest->coming_soon_banner_icon) }}"
    >
</div>

<div class="mb-3">
    <label class="mb-2" for="comingSoonAdditionalImage">
        Дополнительная картинка квеста
    </label>

    @if($quest->coming_soon_additional_image)
        <img
            src="{{ $quest->getImage($quest->coming_soon_additional_image) }}"
            alt=""
            class="quest-admin-image quest-admin-image-additional mb-2"
        >
    @endif

    <input
        id="comingSoonAdditionalImage"
        type="text"
        class="form-control"
        name="coming_soon_additional_image"
        value="{{ old('coming_soon_additional_image', $quest->coming_soon_additional_image) }}"
    >
</div>

<hr class="my-4">

<h5 class="mb-3">Шаги квеста</h5>

@for($i = 1; $i <= 3; $i++)
    @php
        $titleField = "coming_soon_step_{$i}_title";
        $textField = "coming_soon_step_{$i}_text";
    @endphp

    <div class="border rounded p-3 mb-3">
        <div class="fw-bold mb-3">
            Шаг {{ $i }}
        </div>

        <div class="mb-3">
            <label class="mb-2" for="{{ $titleField }}">
                Название
            </label>
            <input
                id="{{ $titleField }}"
                type="text"
                class="form-control"
                name="{{ $titleField }}"
                value="{{ old($titleField, $quest->{$titleField}) }}"
            >
        </div>

        <div>
            <label class="mb-2" for="{{ $textField }}">
                Текст
            </label>
            <textarea
                id="{{ $textField }}"
                class="form-control"
                name="{{ $textField }}"
                rows="3">{{ old($textField, $quest->{$textField}) }}</textarea>
        </div>
    </div>
@endfor

<hr class="my-4">

<div class="mb-4">
    <label class="mb-2" for="comingSoonGallery">
        Галерея
    </label>

    <div class="form-text mb-2">
        Один путь к изображению на строку.
    </div>

    @if($quest->coming_soon_gallery)
        <div class="quest-admin-gallery-preview">
            @foreach(preg_split('/\r\n|\r|\n/', $quest->coming_soon_gallery) as $photoPath)
                @if(trim($photoPath) !== '')
                    <img
                        src="{{ $quest->getImage(trim($photoPath)) }}"
                        alt=""
                        class="quest-admin-gallery-image"
                    >
                @endif
            @endforeach
        </div>
    @endif

    <textarea
        id="comingSoonGallery"
        class="form-control"
        name="coming_soon_gallery"
        rows="6">{{ old('coming_soon_gallery', $quest->coming_soon_gallery) }}</textarea>
</div>
</fieldset>

<button type="submit" class="btn btn-primary">
    Сохранить
</button>
