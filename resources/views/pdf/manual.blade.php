<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>ITREM — Manual Book {{ $role }}</title>
<style>
    @page { margin: 56pt 42pt 52pt; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5pt; line-height: 1.5; color: #232020; }
    h1, h2, h3, h4 { color: #232020; line-height: 1.25; }
    h1 { font-size: 20pt; margin: 0 0 12pt; padding-bottom: 6pt; border-bottom: 1pt solid #DEE4E0; page-break-before: always; }
    h2 { font-size: 14pt; margin: 18pt 0 6pt; }
    h3 { font-size: 12pt; margin: 14pt 0 4pt; }
    img { max-width: 100%; border: 1pt solid #DEE4E0; margin: 6pt 0; }
    code { font-family: 'DejaVu Sans Mono', monospace; font-size: 9.5pt; background: #F1F4F2; padding: 0 2pt; }
    pre { background: #F1F4F2; border: 1pt solid #DEE4E0; padding: 8pt; white-space: pre-wrap; }
    pre code { background: none; padding: 0; }
    blockquote { margin: 8pt 0; padding: 6pt 10pt; border-left: 3pt solid #41B34A; background: #F7F9F8; }
    table { border-collapse: collapse; width: 100%; margin: 8pt 0; }
    th, td { border: 1pt solid #DEE4E0; padding: 4pt 6pt; text-align: left; vertical-align: top; }
    th { background: #F1F4F2; color: #232020; }
    .cover { text-align: center; padding-top: 200pt; }
    .cover .app { font-size: 13pt; color: #6F6969; letter-spacing: 1pt; }
    .cover .title { font-size: 30pt; font-weight: bold; color: #035D30; margin: 18pt 0; }
    .cover .meta { font-size: 11pt; color: #6F6969; }
    .toc { page-break-before: always; }
    .toc h2 { font-size: 20pt; margin-top: 0; }
    .toc ol { list-style: none; padding: 0; font-size: 12pt; }
    .toc li { padding: 4pt 0; border-bottom: 1pt dotted #DEE4E0; }
    .toc a { color: #232020; text-decoration: none; }
</style>
</head>
<body>
    <div class="cover">
        <div class="app">ITREM — IT Renewal &amp; Reminder Management</div>
        <div class="title">Manual Book — {{ $role }}</div>
        <div class="meta">Versi {{ $updatedAt->format('Y.m.d') }} · Dibuat {{ now()->translatedFormat('j F Y') }}</div>
    </div>

    <div class="toc">
        <h2>Daftar Isi</h2>
        <ol>
            @foreach ($toc as $chapter)
                <li><a href="#{{ $chapter['id'] }}">{{ $chapter['title'] }}</a></li>
            @endforeach
        </ol>
    </div>

    {!! $html !!}
</body>
</html>
