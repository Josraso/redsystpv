{extends file='page.tpl'}

{block name='page_title'}{l s='Conectando con el banco' d='Modules.Redsystpv.Shop'}{/block}

{block name='page_content'}
<section id="redsystpv-redirect" class="text-center">
  <form id="redsys-form" action="{$gateway_url}" method="post" {if $use_iframe}target="rsframe"{/if}>
    <input type="hidden" name="Ds_SignatureVersion" value="{$signature_version}">
    <input type="hidden" name="Ds_MerchantParameters" value="{$merchant_parameters}">
    <input type="hidden" name="Ds_Signature" value="{$signature}">
    {if !$use_iframe}
      <p>{l s='Te estamos llevando a la pasarela segura de tu banco. No cierres ni recargues esta página.' d='Modules.Redsystpv.Shop'}</p>
      <button type="submit" class="btn btn-primary">{l s='Continuar al pago' d='Modules.Redsystpv.Shop'}</button>
    {/if}
  </form>
  {if $use_iframe}
    <iframe name="rsframe" title="Redsys" class="w-100" style="min-height:650px;border:0"></iframe>
  {/if}
  <script>document.getElementById('redsys-form').submit();</script>
</section>
{/block}
