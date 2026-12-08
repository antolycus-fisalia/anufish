{{-- # [FRONTEND] Layout dasar HTML seluruh halaman Anufish (meta, token CSRF, judul, & bundle Vite) --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="@yield('document-class')">

{{-- # Bagian <head>: encoding UTF-8, viewport responsif, token CSRF untuk AJAX, dan asset CSS/JS Vite --}}
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Anufish')</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

{{-- # Wadah body utama yang merender section `content` dari layout turunan --}}
<body class="@yield('body-class', 'min-h-screen') bg-gray-50 text-gray-900 antialiased">

    @yield('content')

</body>

</html>
