
@extends('admin.layout')

@section('content')
    <div class="mb-4">
        <div class="h4">Редактировать квест</div>
    </div>

    @if($city)
        <div class="mb-4">
            <div class="h5">
                <a href="{{ route('admin.quests.city', ['city_id' => $city->id]) }}">
                    Квесты в городе {{ $city->title }}
                </a>
            </div>
        </div>
    @endif

    @include('admin.alerts')

    <form class="w-75" method="post" action="{{ route('admin.quests.update', $quest->id) }}"
          autocomplete="off" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        @include('admin.quests.partials.fields', ['quest' => $quest, 'cities' => $cities])
    </form>
@endsection
