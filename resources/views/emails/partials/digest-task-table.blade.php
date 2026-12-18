<table style="width:100%;border-collapse:collapse;font-size:14px;margin:0 0 20px;">
    <thead>
        <tr>
            <th style="text-align:left;border-bottom:2px solid #d8dee4;padding:8px 6px;">Task</th>
            <th style="text-align:left;border-bottom:2px solid #d8dee4;padding:8px 6px;">Role</th>
            <th style="text-align:left;border-bottom:2px solid #d8dee4;padding:8px 6px;">Due date</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr>
                <td style="border-bottom:1px solid #eaeef2;padding:8px 6px;">
                    @if ($row['due_date_is_past_due'])
                        <img src="{{ $warningIconUrl }}" alt="Past due" width="16" height="16" style="vertical-align:middle;margin-right:6px;">
                    @endif
                    <a href="{{ $row['url'] }}" style="color:#0b5f8a;vertical-align:middle;">{{ $row['title'] }}</a>
                    @if (! empty($row['description_teaser']))
                        <div style="margin-top:4px;font-size:12px;color:#5b6b7a;line-height:1.4;">{{ $row['description_teaser'] }}</div>
                    @endif
                    @if (! empty($row['weblinks']))
                        <div style="margin-top:4px;font-size:12px;color:#5b6b7a;">
                            @foreach ($row['weblinks'] as $index => $link)
                                @if ($index > 0)
                                    <span aria-hidden="true"> · </span>
                                @endif
                                <a href="{{ $link['url'] }}" target="_blank" rel="noopener" style="color:#0b5f8a;">{{ $link['name'] }}</a>
                            @endforeach
                        </div>
                    @endif
                </td>
                <td style="border-bottom:1px solid #eaeef2;padding:8px 6px;">{{ $row['role'] }}</td>
                <td style="border-bottom:1px solid #eaeef2;padding:8px 6px;@if($row['due_date_is_past_due']) color:#c62828;font-weight:600; @endif">{{ $row['due_date'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>