<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('titulo', 'Instagram MCP') · Conector MCP</title>
    <style>
        :root { color-scheme: light dark; --bg:#f6f6f4; --card:#fff; --txt:#1d1d1b; --muted:#6b6b66; --line:#e2e2dd; --accent:#c13584; --ok:#1f7a4d; --bad:#b42318; }
        @media (prefers-color-scheme: dark) { :root { --bg:#161615; --card:#21211f; --txt:#ececea; --muted:#a3a39d; --line:#34342f; --ok:#4cc38a; --bad:#f97066; } }
        * { box-sizing: border-box; }
        body { margin:0; font:15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background:var(--bg); color:var(--txt); }
        main { max-width: 560px; margin: 6vh auto; padding: 0 16px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:12px; padding:28px; }
        h1 { font-size:22px; margin:0 0 6px; } h2 { font-size:16px; margin:24px 0 8px; }
        p.muted, .muted { color:var(--muted); }
        label { display:block; font-weight:600; margin:14px 0 4px; }
        input { width:100%; padding:10px 12px; border:1px solid var(--line); border-radius:8px; background:transparent; color:inherit; font:inherit; }
        button, .btn { display:inline-block; border:0; border-radius:8px; padding:10px 16px; font:inherit; font-weight:600; cursor:pointer; background:var(--accent); color:#fff; text-decoration:none; }
        button.sec { background:transparent; color:var(--txt); border:1px solid var(--line); }
        .row { display:flex; gap:10px; margin-top:20px; } .row form { flex:1; } .row button { width:100%; }
        .erro { background:color-mix(in srgb, var(--bad) 12%, transparent); color:var(--bad); padding:10px 12px; border-radius:8px; margin:12px 0; }
        .ok { color:var(--ok); } .bad { color:var(--bad); }
        .status { background:color-mix(in srgb, var(--ok) 12%, transparent); padding:10px 12px; border-radius:8px; margin:12px 0; }
        code { background:color-mix(in srgb, var(--txt) 8%, transparent); padding:2px 6px; border-radius:6px; word-break:break-all; }
        table { width:100%; border-collapse:collapse; font-size:14px; } td { padding:8px 4px; border-top:1px solid var(--line); vertical-align:top; }
    </style>
</head>
<body>
<main>
    <div class="card">
        @if (session('status'))
            <div class="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="erro">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif
        @yield('conteudo')
    </div>
    <p class="muted" style="text-align:center;font-size:13px;margin-top:14px">Conector MCP do Instagram</p>
</main>
</body>
</html>
