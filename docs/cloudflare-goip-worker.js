/**
 * Cloudflare Worker: Puente HTTPS seguro hacia el Gateway GoIP de TAMEP.
 *
 * Flujo:
 *   cPanel (boot.tamep.bo) --HTTPS--> Cloudflare Worker --HTTP--> http://goip.tamep.bo (186.121.251.149:80)
 *
 * Variables de entorno recomendadas en Cloudflare Worker (Settings -> Variables and Secrets):
 *   - GOIP_ORIGIN  (Text):   http://goip.tamep.bo
 *   - BRIDGE_TOKEN (Secret): <token largo y secreto, igual a GOIP_BRIDGE_TOKEN en .env de cPanel>
 */

const ALLOWED_PATHS = new Set([
  '/default/en_US/status.xml',
  '/default/en_US/send.html',
  '/default/en_US/send_status.xml',
]);

export default {
  async fetch(request, env) {
    if (request.method !== 'GET') {
      return new Response('Method Not Allowed', { status: 405 });
    }

    // 1. Validar token secreto para evitar accesos no autorizados
    const expectedToken = (env.BRIDGE_TOKEN || '').trim();
    const receivedToken = (request.headers.get('X-Bridge-Token') || '').trim();
    if (!expectedToken || receivedToken !== expectedToken) {
      return new Response('Unauthorized', { status: 401 });
    }

    // 2. Permitir únicamente rutas necesarias del GoIP
    const incomingUrl = new URL(request.url);
    if (!ALLOWED_PATHS.has(incomingUrl.pathname)) {
      return new Response('Not Found', { status: 404 });
    }

    // 3. Construir URL destino hacia el GoIP (usando subdominio DNS goip.tamep.bo)
    const origin = (env.GOIP_ORIGIN || 'http://goip.tamep.bo').replace(/\/+$/, '');
    const targetUrl = `${origin}${incomingUrl.pathname}${incomingUrl.search}`;

    // 4. Reenviar Basic Auth si viene desde Laravel
    const forwardHeaders = new Headers();
    const authHeader = request.headers.get('Authorization');
    if (authHeader) {
      forwardHeaders.set('Authorization', authHeader);
    }

    try {
      const goipResponse = await fetch(targetUrl, {
        method: 'GET',
        headers: forwardHeaders,
        redirect: 'manual',
      });

      const body = await goipResponse.text();
      return new Response(body, {
        status: goipResponse.status,
        headers: {
          'Content-Type': goipResponse.headers.get('Content-Type') || 'text/plain; charset=utf-8',
          'Cache-Control': 'no-store',
        },
      });
    } catch (err) {
      return new Response(
        `ERROR,Bridge failed to reach GoIP (${origin}): ${err?.message || String(err)}`,
        {
          status: 502,
          headers: { 'Content-Type': 'text/plain; charset=utf-8' },
        }
      );
    }
  },
};

