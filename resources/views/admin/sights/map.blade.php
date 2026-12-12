@extends('admin.layout')

@push('styles')
    <link rel="stylesheet" href="/admin_assets/css/leaflet.css">
    <link rel="stylesheet" href="/admin_assets/css/maplibre-gl.css">
    <link rel="stylesheet" href="/admin_assets/css/sights-map.css?v={{ md5_file(public_path('admin_assets/css/sights-map.css')) }}">
@endpush

@section('content')
    <div class="sights-map" id="sights-map-workspace"
         data-catalog-url="{{ route('admin.sights-map.data') }}"
         data-save-url="{{ route('admin.sights-map.update') }}"
         data-csrf-token="{{ csrf_token() }}" data-user-id="{{ auth()->id() }}">
        <header class="map-toolbar">
            <h1 class="h4 mb-3">Карта достопримечательностей</h1>
            <div class="map-selectors">
                <label>Город <select id="city" disabled></select></label>
                <label>Квест <select id="quest" disabled></select></label>
                <label>Подписи на карте
                    <select id="map-language">
                        <option value="en">English</option>
                        <option value="local">Местные</option>
                    </select>
                </label>
            </div>
        </header>
        <p class="map-error" id="error" role="alert" hidden></p>
        <section class="map-content" aria-label="Карта и список точек">
            <div class="map-panel">
                <div id="map" aria-label="Интерактивная карта"></div>
                <button type="button" id="fit" class="map-button map-fit" disabled>Показать все точки</button>
            </div>
            <aside class="map-sights" aria-label="Достопримечательности квеста">
                <header class="map-sights-header">
                    <h2>Точки квеста <span id="count">0</span></h2>
                    <p id="hint" role="status">Загрузка квестов…</p>
                </header>
                <ol id="list"></ol>
            </aside>
        </section>
        <footer class="map-save-bar">
            <div>
                <p id="changes" role="status">Изменено в квесте: 0</p>
                <p id="save-status" class="map-save-status" role="status">Изменения сохраняются кнопкой «Сохранить координаты».</p>
            </div>
            <div class="map-actions">
                <button type="button" id="save-coordinates" class="map-button map-primary" disabled>Сохранить координаты</button>
            </div>
        </footer>
    </div>
@endsection

@push('scripts')
    <script defer src="/admin_assets/js/leaflet.js"></script>
    <script defer src="/admin_assets/js/maplibre-gl.js"></script>
    <script defer src="/admin_assets/js/leaflet-maplibre-gl.js"></script>
    <script type="module" src="/admin_assets/js/sights-map.js?v={{ md5_file(public_path('admin_assets/js/sights-map.js')) }}"></script>
@endpush
