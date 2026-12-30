@php($names = \App\Filament\Resources\TakbirChallengerResource::PRAYER_NAMES)
{{-- أنماط مضمّنة: ملف CSS الجاهز في Filament لا يضم أصناف Tailwind الجديدة. --}}
<div style="max-height: 32rem; overflow: auto">
    <table style="width: 100%; border-collapse: collapse; text-align: center; font-size: .875rem">
        <thead>
            <tr>
                <th style="padding: .5rem">اليوم</th>
                @foreach ($names as $name)
                    <th style="padding: .5rem">{{ $name }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($getState() as $row)
                <tr style="border-top: 1px solid rgba(128, 128, 128, .25)">
                    <td style="padding: .5rem; white-space: nowrap">{{ $row['date'] }}</td>
                    @foreach ($names as $prayer => $name)
                        <td style="padding: .5rem; white-space: nowrap">
                            @switch($row['prayers'][$prayer])
                                @case('caught')
                                    <span style="color: #0d9488">✓ أدركها</span>
                                    @break
                                @case('missed')
                                    <span style="color: #ef4444">✕ فاتته</span>
                                    @break
                                @default
                                    <span style="opacity: .5">—</span>
                            @endswitch
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
