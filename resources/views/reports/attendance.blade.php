<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 1.5cm 1.2cm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #111; }
    .kop { width: 100%; border-bottom: 2.5px double #111; padding-bottom: 6px; margin-bottom: 12px; }
    .kop td { vertical-align: middle; }
    .kop .text { text-align: center; }
    .kop .agency { font-size: 10pt; }
    .kop .school { font-size: 14pt; font-weight: bold; }
    .kop .address { font-size: 8pt; }
    h1 { font-size: 11pt; text-align: center; margin: 0 0 2px; }
    .period { text-align: center; margin: 0 0 10px; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data th, table.data td { border: 0.6px solid #555; padding: 3px 4px; }
    table.data th { background: #eee; }
    td.num { text-align: center; }
    .sign { width: 40%; margin-left: 60%; margin-top: 24px; }
</style>
</head>
<body>
<table class="kop">
    <tr>
        <td style="width: 70px">
            @if ($logo)
                <img src="{{ $logo }}" style="height: 64px" alt="">
            @endif
        </td>
        <td class="text">
            <div class="agency">{{ config('school.agency') }}</div>
            <div class="school">{{ strtoupper(config('school.name')) }}</div>
            <div class="address">{{ config('school.address') }}</div>
        </td>
        <td style="width: 70px"></td>
    </tr>
</table>

<h1>{{ $title }}</h1>
<p class="period">{{ $period }}</p>

<table class="data">
    <thead>
        <tr>
            @foreach ($headings as $heading)
                <th>{{ $heading }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                @foreach ($row as $key => $value)
                    <td @class(['num' => is_int($value)])>{{ $value }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($headings) }}" class="num">Tidak ada data.</td></tr>
        @endforelse
    </tbody>
</table>

<div class="sign">
    {{ config('school.city') }}, {{ $printedOn }}<br>
    Kepala Sekolah,
    <br><br><br><br>
    <strong>{{ $principal['name'] ?? '........................................' }}</strong><br>
    NIP. {{ $principal['nip'] ?? '' }}
</div>
</body>
</html>
