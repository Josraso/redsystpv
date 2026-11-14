{extends file='page.tpl'}

{block name='page_title'}{l s='Pago seguro' d='Modules.Redsystpv.Shop'}{/block}

{block name='page_content'}
<section id="redsystpv-link" class="row justify-content-center">
  <div class="col-12 col-md-8 col-lg-6">
    <div class="card">
      <div class="card-body text-center">
        {if $rs_retry}
          <div class="alert alert-warning text-left">{l s='El intento anterior no se completó. Puedes volver a intentarlo.' d='Modules.Redsystpv.Shop'}</div>
        {/if}
        <p class="text-muted mb-1">{$rs_shop_name}</p>
        <p class="h1 mb-2">{$rs_amount_fmt}</p>
        <p class="mb-4">{$rs_link.concept}</p>
        {if $rs_link.customer_name}
          <p class="small text-muted">{l s='A nombre de' d='Modules.Redsystpv.Shop'} {$rs_link.customer_name}</p>
        {/if}
        <form id="rs-link-form" action="{$gateway_url}" method="post">
          <input type="hidden" name="Ds_SignatureVersion" value="{$signature_version}">
          <input type="hidden" name="Ds_MerchantParameters" value="{$merchant_parameters}">
          <input type="hidden" name="Ds_Signature" value="{$signature}">
          <button type="submit" class="btn btn-primary btn-lg btn-block w-100">
            {l s='Pagar ahora' d='Modules.Redsystpv.Shop'}
          </button>
        </form>
        <p class="small text-muted mt-3 mb-0">{l s='Serás redirigido a la pasarela segura de tu banco (Redsys).' d='Modules.Redsystpv.Shop'}</p>
      </div>
    </div>
  </div>
</section>
{/block}
