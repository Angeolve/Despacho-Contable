<form action="{{ route('logout') }}" method="post" class="client-logout">
    @csrf
    <button type="submit"><x-client.icon name="logout" /><span>Cerrar sesión</span></button>
</form>
