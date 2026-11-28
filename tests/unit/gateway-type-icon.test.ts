import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { GatewayTypeIcon } from '$app/pages/clients/show/components/GatewayTypeIcon';

describe('bandeiras dos cartões', () => {
  it('preserva Visa e usa o ícone American Express para amex', () => {
    const visa = renderToStaticMarkup(createElement(GatewayTypeIcon, { name: 'visa' }));
    const amex = renderToStaticMarkup(createElement(GatewayTypeIcon, { name: 'amex' }));
    const americanExpress = renderToStaticMarkup(createElement(GatewayTypeIcon, { name: 'american_express' }));

    expect(visa).toContain('alt="Visa"');
    expect(amex).toBe(americanExpress);
    expect(amex).toContain('alt="American Express"');
  });

  it('identifica Elo, Hipercard e novas bandeiras em texto', () => {
    for (const name of ['elo', 'hipercard', 'nova_bandeira', 'unknown']) {
      expect(renderToStaticMarkup(createElement(GatewayTypeIcon, { name })))
        .toBe(`<span>${name}</span>`);
    }
  });
});
