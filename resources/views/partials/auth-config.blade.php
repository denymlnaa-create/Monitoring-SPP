    <script>
        window.APP_AUTH = {
            id: @json(auth()->user()?->id ?? null),
            isAdmin: @json(auth()->user()?->isAdmin() ?? false),
            canEdit: @json(auth()->user()?->canEdit() ?? false),
            isEditor: @json(auth()->user()?->canEdit() ?? false),
            role: @json(auth()->user()?->role ?? 'read_only'),
            roleLabel: @json(auth()->user()?->roleLabel() ?? 'Read Only'),
            name: @json(auth()->user()?->name ?? 'Pengguna'),
            username: @json(auth()->user()?->username ?? '')
        };
        window.APP_ROUTES = {
            dashboard: @json(route('dashboard')),
            panduan: @json(route('panduan')),
            rekapSp2d: @json(route('rekap-sp2d')),
            riwayat: @json(route('riwayat-aktivitas'))
        };
    </script>
