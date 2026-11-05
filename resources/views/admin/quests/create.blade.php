
@extends('admin.layout')

@section('content')
    <div class="mb-4">
        <div class="h4">Добавить квест</div>
    </div>

    @include('admin.alerts')

    <form class="w-75" method="post" action="{{ route('admin.quests.store') }}" enctype="multipart/form-data">
        @csrf

        @include('admin.quests.partials.fields', ['quest' => $quest, 'cities' => $cities])
    </form>
@endsection
