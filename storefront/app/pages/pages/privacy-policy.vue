<script setup lang="ts">
import StaticInfoPage from '../../components/StaticInfoPage.vue'

const page = {
  eyebrow: 'YOUR PRIVACY',
  title: 'Privacy Policy',
  subtitle: 'How MADINA Scale uses information for orders, customer support, website analytics and advertising measurement.',
  icon: 'shield-check',
  notice: 'This policy describes the website measurement controls currently implemented. MADINA should confirm its legal entity details, contact channel, retention periods and applicable local legal requirements before public launch.',
  sections: [
    {
      title: 'Information we receive',
      paragraphs: [
        'When you place an order or contact MADINA, we may process your name, phone number, email address, delivery details, order contents, payment status and support messages to provide the requested service.',
        'If you allow optional analytics or advertising technologies, the website may also process device/browser identifiers, page interactions, referring pages, campaign parameters such as UTM values, Google click identifiers and Meta click identifiers.'
      ]
    },
    {
      title: 'Essential storage and optional measurement',
      paragraphs: [
        'Essential session storage is used for shopping cart, checkout security and core storefront functionality. Optional analytics and advertising measurement remain disabled until you make a choice through the privacy banner.',
        'Analytics consent may enable Google Tag Manager and Google Analytics measurement. Advertising consent may enable advertising tags configured in Google Tag Manager and server-side Meta Conversions API matching. Provider tags must also respect the consent signals sent by the website.',
        'You can change or withdraw optional choices using the Privacy choices control on the website. Withdrawing consent stops future optional measurement and revokes pending server-side events for the current browser session before delivery. An event already in-flight to a provider cannot be recalled.'
      ]
    },
    {
      title: 'Google and Meta measurement',
      paragraphs: [
        'Where the relevant consent is granted and the integration is configured, MADINA may send ecommerce events such as product views, cart actions, checkout steps, purchases and refunds to Google Analytics and advertising platforms. Purchase value, currency and order reference come from the MADINA order system, not from browser-submitted revenue values.',
        'For eligible Meta event matching, contact identifiers such as email or phone may be normalized and SHA-256 hashed before transmission. Browser identifiers may be shared where permitted. Raw payment credentials are never included in marketing events.',
        'Google and Meta process information under their own privacy terms. MADINA should publish links to the applicable provider policies and configure retention and data-sharing settings in those accounts.'
      ]
    },
    {
      title: 'Attribution, sharing and retention',
      paragraphs: [
        'Where consent and applicable rules permit, campaign source information may be retained as first-touch and last-touch attribution against an order. Provider delivery records contain event identifiers, delivery status, retry details and limited event metadata for reconciliation and troubleshooting.',
        'Information may be shared with payment, delivery, hosting, analytics and advertising service providers only for the relevant service or consented measurement purpose. Access should be restricted and records retained only as long as operational, legal and financial requirements justify.'
      ]
    },
    {
      title: 'Your choices and requests',
      paragraphs: [
        'You may reject optional analytics and advertising storage, or change your choices later using Privacy choices. You may also contact MADINA through the website contact channel to ask about personal information associated with your account or order.',
        'Order, payment and accounting records may need to be retained to meet contractual, tax, fraud-prevention and legal obligations even when optional marketing consent is withdrawn.'
      ]
    }
  ]
} as const

useSeoMeta({ title: `${page.title} | MADINA Scale`, description: page.subtitle })
</script>

<template>
  <StaticInfoPage v-bind="page" />
</template>
