<table role="presentation" class="dc-task-table" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;font-size:14px;margin:0 0 20px;">
    <thead>
        <tr>
            <th align="left" style="text-align:left;border-bottom:2px solid #d8dee4;padding:8px 6px;font-family:Segoe UI,Helvetica,Arial,sans-serif;">Task</th>
            <th align="left" style="text-align:left;border-bottom:2px solid #d8dee4;padding:8px 6px;font-family:Segoe UI,Helvetica,Arial,sans-serif;">Role</th>
            <th align="left" style="text-align:left;border-bottom:2px solid #d8dee4;padding:8px 6px;font-family:Segoe UI,Helvetica,Arial,sans-serif;">Due date</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($rows as $row)
        <tr>
            <td class="dc-stack-col" valign="top" style="border-bottom:1px solid #eaeef2;padding:8px 6px;font-family:Segoe UI,Helvetica,Arial,sans-serif;">
                <span class="dc-stack-label" style="display:none;">Task</span>
                @if ($row['due_date_is_past_due'])
                    <img src="{{ $warningIconUrl }}" alt="Past due" width="16" height="16" style="vertical-align:middle;margin-right:6px;border:0;">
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
            <td class="dc-stack-col" valign="top" style="border-bottom:1px solid #eaeef2;padding:8px 6px;font-family:Segoe UI,Helvetica,Arial,sans-serif;">
                <span class="dc-stack-label" style="display:none;">Role</span>{{ $row['role'] }}
            </td>
            <td class="dc-stack-col" valign="top" style="border-bottom:1px solid #eaeef2;padding:8px 6px;font-family:Segoe UI,Helvetica,Arial,sans-serif;@if($row['due_date_is_past_due']) color:#c62828;font-weight:600; @endif">
                <span class="dc-stack-label" style="display:none;">Due date</span>{{ $row['due_date'] }}
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
