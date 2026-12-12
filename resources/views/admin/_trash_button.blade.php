<form class="d-inline-block" method="post" action="{{ $action }}" onsubmit="return confirm('Переместить в корзину?')">
  @csrf
  @method('DELETE')
  <button type="submit" class="btn btn-sm btn-outline-danger ms-2">В корзину</button>
</form>
