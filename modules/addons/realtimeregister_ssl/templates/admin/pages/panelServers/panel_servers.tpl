<div class="panel panel-default">
    <div class="panel-heading">{$ADDONLANG->T('header')}</div>
    <div class="panel-body">
        <p>{$ADDONLANG->T('explanation')}</p>
        {if $servers}
            <form method="post" action="addonmodules.php?module=realtimeregister_ssl&amp;addon-page=panelServers">
                {$tokenField}
                <input type="hidden" name="addon-action" value="saveItem"/>
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>{$ADDONLANG->T('table', 'name')}</th>
                            <th>{$ADDONLANG->T('table', 'type')}</th>
                            <th>{$ADDONLANG->T('table', 'host')}</th>
                            <th>{$ADDONLANG->T('table', 'verify')}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$servers item=server}
                            <tr>
                                <td>{$server.name|escape:'html'}</td>
                                <td>{$server.type|escape:'html'}</td>
                                <td>
                                    {$server.host|escape:'html'}
                                    {if !$server.hasHostname}
                                        <br/><small>{$ADDONLANG->T('noHostname')}</small>
                                    {/if}
                                </td>
                                <td>
                                    <input type="hidden" name="server_ids[]" value="{$server.id}"/>
                                    <input type="checkbox" name="verify_tls[]" value="{$server.id}"
                                           {if $server.verify}checked="checked"{/if}/>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-default checkPanelCertificate"
                                            data-id="{$server.id}">{$ADDONLANG->T('button', 'checkCertificate')}</button>
                                </td>
                            </tr>
                        {/foreach}
                    </tbody>
                </table>
                <button type="submit" class="btn btn-success">{$ADDONLANG->T('button', 'save')}</button>
            </form>
        {else}
            <p>{$ADDONLANG->T('noServers')}</p>
        {/if}
    </div>
</div>
<script>
    {literal}
        $(document).on('click', '.checkPanelCertificate', function () {
            const verify = $(this).closest('tr').find('input[name="verify_tls[]"]');
            JSONParser.request('checkCertificate', {server_id: $(this).data('id')}, function (data) {
                if (data.success) {
                    // Not saved yet, the admin confirms with the save button
                    verify.prop('checked', true);
                }
            });
        });
    {/literal}
</script>
