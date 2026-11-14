{extends file='page.tpl'}

{block name='page_title'}{l s='Pago' d='Modules.Redsystpv.Shop'}{/block}

{block name='page_content'}
<section id="redsystpv-link-result" class="row justify-content-center">
  <div class="col-12 col-md-8 col-lg-6">
    <div class="card">
      <div class="card-body text-center">
        <p class="text-muted mb-1">{$rs_link.concept}</p>
        <p class="h3 mb-3">{$rs_amount_fmt}</p>
        {if $rs_state == 'paid'}
          <div class="alert alert-success mb-0">{l s='Pago recibido. ¡Gracias!' d='Modules.Redsystpv.Shop'}</div>
        {elseif $rs_state == 'pending'}
          <div class="alert alert-info mb-0">{l s='Estamos confirmando el pago con el banco. Si se ha realizado correctamente, recibirás la confirmación en unos minutos.' d='Modules.Redsystpv.Shop'}</div>
        {elseif $rs_state == 'failed'}
          <div class="alert alert-danger">{l s='El pago no se ha completado.' d='Modules.Redsystpv.Shop'}</div>
          <a class="btn btn-primary" href="{$rs_retry_url}">{l s='Volver a intentarlo' d='Modules.Redsystpv.Shop'}</a>
        {elseif $rs_state == 'expired'}
          <div class="alert alert-warning mb-0">{l s='Este enlace de pago ha caducado. Contacta con la tienda.' d='Modules.Redsystpv.Shop'}</div>
        {elseif $rs_state == 'cancelled'}
          <div class="alert alert-warning mb-0">{l s='Este enlace de pago ya no está disponible. Contacta con la tienda.' d='Modules.Redsystpv.Shop'}</div>
        {else}
          <div class="alert alert-danger mb-0">{l s='No se puede procesar el pago en este momento. Contacta con la tienda.' d='Modules.Redsystpv.Shop'}</div>
        {/if}
      </div>
    </div>
  </div>
</section>
{/block}
