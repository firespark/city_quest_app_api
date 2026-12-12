@extends('admin.layout')

@section('content')

  <div class="mb-4">
    <div class="h4">Пользователи</div>
  </div>
  <div class="mb-4">
    <a href="{{route('admin.users.create')}}" class="btn btn-primary">Добавить пользователя</a>
  </div>
  @include('admin.alerts')
  <form method="get" action="{{ route('admin.users.index') }}" class="mb-4">
    <label for="profile_id" class="form-label">Номер профиля</label>
    <div class="d-flex flex-wrap gap-2">
      <input id="profile_id" name="profile_id" class="form-control w-auto" type="number" min="1" step="1" value="{{ old('profile_id', $profileId) }}">
      <button class="btn btn-outline-primary" type="submit">Найти</button>
      @if ($profileId !== null)
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">Показать всех</a>
      @endif
    </div>
  </form>
  <div class="table-responsive">
    <table class="table table-bordered table-hover">
      <thead>
        <tr>
          <th scope="col">#</th>
          <th scope="col">Имя</th>
          <th scope="col">Email</th>
          <th scope="col">Роль</th>
          <th scope="col">Купленные квесты</th> {{-- Новая колонка --}}
          <th scope="col">Игры</th>
          <th scope="col"></th>
        </tr>
      </thead>
      <tbody>
        @forelse($users as $user)
          <tr>
            <th scope="row">{{$user->id}}</th>
            <td>{{$user->name}}</td>
            <td>{{$user->email}}</td>
            <td>
              @if($user->role == 1)
                <span class="badge bg-danger">Админ</span>
              @endif
            </td>
            <td>
              @if($user->purchasedQuests && $user->purchasedQuests->count() > 0)
                <div class="d-flex flex-wrap gap-1">
                  @foreach($user->purchasedQuests as $quest)
                    <a href="{{ route('admin.quests.edit', $quest->id) }}" class="quest-badge text-decoration-none"
                      title="Редактировать квест">
                      {{ $quest->title }}
                    </a>
                  @endforeach
                </div>
              @else
                <span class="text-muted small">-</span>
              @endif
            </td>
            <td>
              <a href="{{route('admin.games.user', ['user_id' => $user->id])}}">{{$user->games->count()}}</a>
            </td>
            <td>
              <div class="d-flex">
                <a href="{{route('admin.users.edit', $user->id)}}"><i class="far fa-edit"></i></a>&nbsp;
                <form method="post" action="{{ route('admin.users.destroy', $user->id) }}">
                  @csrf
                  <input name="_method" type="hidden" value="delete">

                  <button onclick="return confirm('Вы уверены, что хотите удалить этот элемент?')" class="delete-button"
                    type="submit">
                    <i class="fas fa-times-circle"></i>
                  </button>
                </form>
              </div>
            </td>
          </tr>
        @empty
          <tr><td colspan="7">Профиль не найден.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $users->links('vendor.pagination.default') }}

@endsection
