<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Demostración local · W&A Balance</title>
    @vite('resources/css/client.css')
</head>
<body class="client-panel">
    <main class="client-content">
        <div class="client-page-heading"><div><p class="client-eyebrow">Sprint 2 · Entorno aislado de desarrollo</p><h1>Demostración de captura fiscal</h1><p>Utiliza exclusivamente datos ficticios. Esta demostración guarda en SQLite temporal, sin conexión a MySQL ni al SAT.</p></div></div>
        <section class="client-card">
            <h2>Cliente de demostración</h2>
            <p>Entrarás con una cuenta ficticia de rol Cliente. No necesitas correo ni contraseña. La sesión y los borradores pertenecen únicamente a este entorno.</p>
            <form action="{{ route('login') }}" method="post">@csrf<button class="client-button client-button-primary" type="submit">Entrar con cliente ficticio</button></form>
            <p>No se realizan cálculos fiscales, contrataciones ni pagos.</p>
        </section>
    </main>
</body>
</html>
