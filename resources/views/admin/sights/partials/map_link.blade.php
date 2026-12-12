<div class="mt-2" data-sight-map-link data-sight-id="{{ isset($mapSight) ? $mapSight->id : '' }}"
     data-user-id="{{ auth()->id() }}">
    <a href="{{ route('admin.sights-map.index', isset($mapSight) ? ['quest' => $mapSight->quest_id, 'sight' => $mapSight->id] : ['city' => 'tbilisi']) }}"
       target="_blank" rel="noopener">
        <i class="fas fa-map-marked-alt"></i> Открыть на карте
    </a>
    <div class="text-success mt-1" data-map-saved hidden><small>Координаты обновлены с карты.</small></div>
</div>

@once
    @push('scripts')
        <script defer src="/admin_assets/js/sights-map-form-link.js?v={{ md5_file(public_path('admin_assets/js/sights-map-form-link.js')) }}"></script>
    @endpush
@endonce
