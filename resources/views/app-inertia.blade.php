<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title inertia>{{ \App\Models\SystemSetting::getInstitutionName() }}</title>
    @vite(['resources/css/app.css', 'resources/js/inertia-app.ts'])
    @inertiaHead
</head>
<body class="bg-neutral-950 antialiased">
    @inertia
</body>
</html>
