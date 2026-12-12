@extends('admin.layout')

@section('content')
  <h1 class="h4 mb-4">{{ $title }}</h1>
  <a href="{{ route('admin.' . $section . '.index') }}" class="btn btn-outline-secondary mb-4">К списку</a>

  @include('admin.alerts')

  @if ($items->isEmpty())
    <p>Корзина пуста.</p>
  @else
    <div class="table-responsive">
      <table class="table table-bordered align-middle">
        <thead>
          <tr>
            <th scope="col">#</th>
            <th scope="col">Название</th>
            <th scope="col">{{ $section === 'sights' ? 'Квест' : 'Город' }}</th>
            <th scope="col">Дата удаления</th>
            <th scope="col">Действие</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($items as $item)
            <tr>
              <th scope="row">{{ $item->id }}</th>
              <td>{{ $item->title }}</td>
              <td>{{ $section === 'sights' ? $item->getQuestTitle() : $item->getCityTitle() }}</td>
              <td>{{ $item->deleted_at->format('d.m.Y H:i') }}</td>
              <td>
                @if ($section === 'sights' && $item->quest?->trashed())
                  <a href="{{ route('admin.quests.trash') }}">Сначала восстановите квест</a>
                @else
                  <form method="post" action="{{ route('admin.' . $section . '.restore', $item->id) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-sm btn-outline-primary">Восстановить</button>
                  </form>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif

  {{ $items->links('vendor.pagination.default') }}
@endsection
