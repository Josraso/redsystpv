{extends file='page.tpl'}
{block name='content'}
<section id="redsys-return-pending" class="card card-block" style="text-align:center;padding:40px 15px">
  {if $rs_refresh_url}
    <h2>{l s='Confirmando tu pago con el banco...' d='Modules.Redsystpv.Shop'}</h2>
    <p>{l s='Espera unos segundos, no cierres esta pagina.' d='Modules.Redsystpv.Shop'}</p>
    <script>setTimeout(function(){ window.location.href = {$rs_refresh_js nofilter}; }, 3000);</script>
  {else}
    <h2>{l s='Estamos procesando tu pago' d='Modules.Redsystpv.Shop'}</h2>
    <p>{l s='El banco aun no nos ha confirmado la operacion. Si el cargo se ha realizado, recibiras un email con la confirmacion del pedido en unos minutos.' d='Modules.Redsystpv.Shop'}</p>
    <p><a class="btn btn-primary" href="{$urls.pages.history}">{l s='Ver mis pedidos' d='Modules.Redsystpv.Shop'}</a></p>
  {/if}
</section>
{/block}
