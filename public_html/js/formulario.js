/* Castello - formulario de orcamento.
   Carregado depois de js/main.js, em arquivo proprio.

   Aqui vive tudo que e envio: token de CSRF, campos ocultos, utm, time-trap,
   validacao, POST em enviar.php e a tela de sucesso. Abrir e fechar o modal,
   foco preso, mascara do WhatsApp e o campo condicional de modelo ficam com o
   main.js, que e so interface.

   As funcoes puras ficam em window.CastelloFormulario (e em module.exports,
   quando rodando no Node) para poderem ser testadas sem navegador. */
(function () {
  'use strict';

  var ENDPOINT = 'enviar.php';
  var CSRF_ENDPOINT = 'csrf.php';
  var CHAVE_UTM = 'castello_utm';
  var CAMPOS_UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
  var TEMPO_MINIMO_MS = 3000;
  var WA_PHONE = '5548998244494';
  var ROTULOS = [
    ['nome', 'Nome'],
    ['whatsapp', 'WhatsApp'],
    ['busca', 'O que busca'],
    ['modelo', 'Modelo de interesse'],
    ['metragem', 'Metragem aproximada'],
    ['garagem', 'Garagem'],
    ['cidade', 'Cidade/região'],
    ['mensagem', 'Mensagem']
  ];

  var api = {};

  /* ---------- funcoes puras (testadas por testes/formulario.test.js) ---------- */

  api.utmDaUrl = function (busca) {
    var achados = {};
    String(busca == null ? '' : busca).replace(/^\?/, '').split('&').forEach(function (par) {
      if (!par) return;
      var corte = par.indexOf('=');
      var nome = corte < 0 ? par : par.slice(0, corte);
      var valor = corte < 0 ? '' : par.slice(corte + 1);
      try {
        nome = decodeURIComponent(nome.replace(/\+/g, ' '));
        valor = decodeURIComponent(valor.replace(/\+/g, ' '));
      } catch (e) { return; }
      if (CAMPOS_UTM.indexOf(nome) >= 0 && valor) achados[nome] = valor.slice(0, 200);
    });
    return achados;
  };

  api.utmLer = function (store) {
    try {
      var cru = store && store.getItem(CHAVE_UTM);
      var obj = cru ? JSON.parse(cru) : null;
      if (!obj || typeof obj !== 'object') return {};
      var limpo = {};
      CAMPOS_UTM.forEach(function (c) {
        if (typeof obj[c] === 'string' && obj[c]) limpo[c] = obj[c];
      });
      return limpo;
    } catch (e) {
      return {};
    }
  };

  api.utmGravar = function (obj, store) {
    try {
      store.setItem(CHAVE_UTM, JSON.stringify(obj));
      return true;
    } catch (e) {
      return false;
    }
  };

  /* Parametro na URL sempre sobrescreve o que estava guardado. */
  api.utmResolver = function (busca, store) {
    var guardadas = api.utmLer(store);
    var daUrl = api.utmDaUrl(busca);
    var fim = {};
    CAMPOS_UTM.forEach(function (c) { if (guardadas[c]) fim[c] = guardadas[c]; });
    CAMPOS_UTM.forEach(function (c) { if (daUrl[c]) fim[c] = daUrl[c]; });
    if (Object.keys(daUrl).length) api.utmGravar(fim, store);
    return fim;
  };

  var DDDS = '11 12 13 14 15 16 17 18 19 21 22 24 27 28 31 32 33 34 35 37 38 41 42 43 44 45 46 47 48 49 51 53 54 55 61 62 63 64 65 66 67 68 69 71 73 74 75 77 79 81 82 83 84 85 86 87 88 89 91 92 93 94 95 96 97 98 99'.split(' ');

  /* Celular em 11 digitos, ou null. Mesma regra de lead_whatsapp_digitos(),
     no lib/leads.php: DDD que existe, comeca com 9, sem o 55 do pais. */
  api.whatsappDigitos = function (valor) {
    var d = String(valor == null ? '' : valor).replace(/\D/g, '');
    if ((d.length === 12 || d.length === 13) && d.slice(0, 2) === '55') d = d.slice(2);
    if (d.length !== 11 || DDDS.indexOf(d.slice(0, 2)) < 0 || d.charAt(2) !== '9') return null;
    if (/^\d\d(\d)\1+$/.test(d)) return null;
    return d;
  };

  var PAISES = '54 598 595 56 591 51 57 1 351 34 39 49 33 44 41 31 81'.split(' ');

  /* WhatsApp como o servidor grava, ou null. Mesma regra de
     lead_whatsapp_normalizar(), no lib/leads.php. */
  api.whatsappNormalizar = function (valor, pais) {
    pais = pais || '55';
    var d;
    if (pais === '55') {
      d = api.whatsappDigitos(valor);
      return d === null ? null : api.mascaraWhatsapp(d);
    }
    d = String(valor == null ? '' : valor).replace(/\D/g, '');
    if (pais === 'outro') {
      if (d.slice(0, 2) === '00') d = d.slice(2);
      if (d.slice(0, 2) === '55') return api.whatsappNormalizar(d, '55');
      return (d.length < 8 || d.length > 15) ? null : '+' + d;
    }
    if (PAISES.indexOf(pais) < 0) return null;
    if (d.indexOf(pais) === 0 && d.length > pais.length + 7) d = d.slice(pais.length);
    if (pais !== '39') d = d.replace(/^0+/, '');
    var total = pais.length + d.length;
    if (d.length < 6 || total < 8 || total > 15 || /^(\d)\1+$/.test(d)) return null;
    return '+' + pais + ' ' + d;
  };

  /* Mascara do campo: (48) 99824-4494. Quem digita o 55 do pais na frente
     ganha ate 13 digitos; passou de 11 comecando com 55, o 55 sai. */
  api.mascaraWhatsapp = function (valor, pais) {
    if (pais && pais !== '55') {
      /* fora do Brasil: numeros e espacos, como a pessoa estiver acostumada */
      return String(valor == null ? '' : valor).replace(/[^\d +]/g, '').replace(/(?!^)\+/g, '').slice(0, 22);
    }
    var d = String(valor == null ? '' : valor).replace(/\D/g, '').slice(0, 13);
    if (d.length > 11 && d.slice(0, 2) === '55') d = d.slice(2);
    d = d.slice(0, 11);
    if (d.length <= 2) return d;
    if (d.length <= 7) return '(' + d.slice(0, 2) + ') ' + d.slice(2);
    var corte = d.length > 10 ? 7 : 6;
    return '(' + d.slice(0, 2) + ') ' + d.slice(2, corte) + '-' + d.slice(corte);
  };

  /* Mesmas regras do enviar.php, para o erro aparecer antes da viagem. */
  api.validar = function (dados) {
    var ruins = [];
    var nome = String((dados && dados.nome) || '').trim();
    var busca = String((dados && dados.busca) || '').trim();
    if (nome.length < 2) ruins.push('nome');
    if (api.whatsappNormalizar((dados && dados.whatsapp) || '', dados && dados.ddi) === null) ruins.push('whatsapp');
    if (!busca) ruins.push('busca');
    return ruins;
  };

  api.mensagemDeErro = function (campos, pais) {
    var lista = campos || [];
    if (lista.indexOf('nome') < 0 && lista.indexOf('whatsapp') >= 0 && pais && pais !== '55') {
      return pais === 'outro'
        ? 'Confira o seu WhatsApp: código do país e número, só com algarismos.'
        : 'Confira o seu WhatsApp: número com o código de área, sem o código do país.';
    }
    if (lista.indexOf('nome') >= 0) return 'Preencha seu nome.';
    if (lista.indexOf('whatsapp') >= 0) return 'Confira o seu WhatsApp: DDD com 2 números e celular com 9 números, começando com 9.';
    if (lista.indexOf('busca') >= 0) return 'Escolha o que você busca.';
    return 'Confira os campos e tente de novo.';
  };

  api.resumoWhatsapp = function (dados) {
    return ROTULOS.map(function (par) {
      var valor = String((dados && dados[par[0]]) || '').trim();
      if (par[0] === 'whatsapp' && valor) valor = api.whatsappNormalizar(valor, dados.ddi) || valor;
      return valor ? par[1] + ': ' + valor : null;
    }).filter(Boolean).join('\n');
  };

  /* ---------- token de CSRF ---------- */

  var tokenGuardado = '';

  api.tokenDaResposta = function (dados) {
    if (!dados || typeof dados !== 'object') return '';
    var t = dados.token;
    return (typeof t === 'string' && t.length >= 8) ? t : '';
  };

  api.esquecerToken = function () {
    tokenGuardado = '';
  };

  /* O token e buscado na abertura do modal, para quem so le o site nao fazer
     requisicao nem receber cookie de sessao. A excecao e o formulario
     embutido na pagina de contato: ali o formulario ja esta aberto quando a
     pagina carrega, entao o token vem no carregamento. Recebe o <form>. */
  api.tokenNoCarregamento = function (form) {
    if (!form || typeof form.closest !== 'function') return false;
    return !form.closest('#quoteModal');
  };

  /* buscar devolve uma promessa com o objeto que o csrf.php respondeu.
     O token vale pela sessao de pagina inteira: abrir, fechar e reabrir o
     modal nao busca de novo. Falha nao e guardada, para a proxima abertura
     tentar outra vez. */
  api.obterToken = function (buscar) {
    if (tokenGuardado) return Promise.resolve(tokenGuardado);
    return Promise.resolve()
      .then(function () { return buscar(); })
      .then(function (dados) {
        tokenGuardado = api.tokenDaResposta(dados);
        return tokenGuardado;
      })
      .catch(function () { return ''; });
  };

  if (typeof window !== 'undefined') window.CastelloFormulario = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;

  /* ---------- ligacao com a pagina ---------- */

  if (typeof document === 'undefined') return;

  var form = document.getElementById('quoteForm');
  if (!form) return;

  var embutido = api.tokenNoCarregamento(form);

  var status = document.getElementById('quoteStatus');
  var botao = document.getElementById('quoteSubmit');
  var painelDone = document.getElementById('quoteDone');
  var doneMsg = document.getElementById('quoteDoneMsg');
  var doneTitulo = painelDone ? painelDone.querySelector('h3') : null;
  var wppLink = document.getElementById('quoteWppLink');
  var abertoEm = Date.now();

  /* Guarda a utm logo na chegada, mesmo que o visitante nunca abra o modal:
     ela precisa sobreviver a navegacao entre a home e a pagina Flex. */
  api.utmResolver(window.location.search, window.sessionStorage);

  function dizer(texto) {
    if (status) status.textContent = texto || '';
  }

  function campoOculto(nome, valor) {
    var el = form.querySelector('[name="' + nome + '"]');
    if (!el) {
      el = document.createElement('input');
      el.type = 'hidden';
      el.name = nome;
      form.appendChild(el);
    }
    el.value = valor == null ? '' : String(valor);
    return el;
  }

  function preencherOcultos() {
    var utm = api.utmResolver(window.location.search, window.sessionStorage);
    campoOculto('pagina', window.location.pathname || '/');
    campoOculto('referrer', document.referrer || '');
    CAMPOS_UTM.forEach(function (c) { campoOculto(c, utm[c] || ''); });
    campoOculto('ts', String(abertoEm));
  }

  /* credentials same-origin e obrigatorio: sem o cookie de sessao o token que
     volta nao bate com o que o enviar.php espera. */
  function buscarTokenNoServidor() {
    return fetch(CSRF_ENDPOINT, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      cache: 'no-store'
    }).then(function (resposta) {
      if (!resposta.ok) throw new Error('http ' + resposta.status);
      return resposta.json();
    });
  }

  /* Chamada na abertura do modal (ou no carregamento, quando o formulario
     esta embutido na pagina): quem so le o site nao faz requisicao nem
     recebe cookie de sessao. */
  function garantirToken() {
    return api.obterToken(buscarTokenNoServidor).then(function (token) {
      campoOculto('csrf', token);
      if (!token) {
        dizer('Não deu pra preparar o envio agora. Tente de novo em alguns segundos.');
      }
      return token;
    });
  }

  function limparErros() {
    ['q-nome', 'q-whatsapp', 'q-busca'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) {
        el.classList.remove('is-error');
        el.removeAttribute('aria-invalid');
      }
    });
  }

  function marcarErros(campos) {
    var mapa = { nome: 'q-nome', whatsapp: 'q-whatsapp', busca: 'q-busca' };
    (campos || []).forEach(function (campo) {
      var el = document.getElementById(mapa[campo]);
      if (el) {
        el.classList.add('is-error');
        el.setAttribute('aria-invalid', 'true');
      }
    });
    var primeiro = document.getElementById(mapa[(campos || [])[0]]);
    if (primeiro) primeiro.focus({ preventScroll: true });
  }

  function restaurar(rotulo) {
    if (botao) {
      botao.disabled = false;
      botao.textContent = rotulo;
    }
  }

  function mostrarDone(entregue, dados) {
    if (!painelDone) return;
    form.hidden = true;
    painelDone.hidden = false;
    if (doneTitulo) doneTitulo.textContent = entregue ? 'Pedido enviado' : 'Pedido pronto pra enviar';
    if (doneMsg) {
      doneMsg.textContent = entregue
        ? 'Recebemos seu pedido! Nossa equipe vai entrar em contato com voc\u00ea, com todo o carinho que o seu sonho merece.'
        : 'Não deu pra enviar pelo site agora. Toque no botão abaixo para mandar seu pedido no WhatsApp da Castello.';
    }
    if (wppLink) {
      /* O WhatsApp so aparece como plano B, quando o site nao conseguiu
         entregar o pedido: e o que garante que o lead nao se perde. */
      wppLink.hidden = entregue;
      wppLink.href = 'https://wa.me/' + WA_PHONE + '?text=' +
        encodeURIComponent('Olá! Quero um orçamento de casa de madeira.\n\n' + api.resumoWhatsapp(dados));
      if (!entregue) wppLink.focus({ preventScroll: true });
    }
  }

  function dadosDoForm(fd) {
    var saida = {};
    ROTULOS.forEach(function (par) {
      saida[par[0]] = (fd.get(par[0]) || '').toString();
    });
    saida.ddi = (fd.get('ddi') || '55').toString();
    return saida;
  }

  function postar(fd, dados) {
    var rotulo = botao ? botao.textContent : '';
    if (botao) {
      botao.disabled = true;
      botao.textContent = 'Enviando...';
    }
    dizer('');

    fetch(ENDPOINT, {
      method: 'POST',
      body: fd,
      headers: { Accept: 'application/json' },
      credentials: 'same-origin'
    })
      .then(function (resposta) {
        return resposta.text().then(function (texto) {
          var json = null;
          try { json = JSON.parse(texto); } catch (e) { json = null; }
          return { http: resposta.status, dados: json };
        });
      })
      .then(function (r) {
        if (r.http === 200 && r.dados && r.dados.ok === true) {
          /* medicao: so existe quando o ID esta preenchido no painel */
          if (typeof window.gtag === 'function') window.gtag('event', 'generate_lead');
          if (typeof window.fbq === 'function') window.fbq('track', 'Lead');
          if (window.castelloGtm && window.dataLayer) window.dataLayer.push({ event: 'generate_lead' });
          /* Restaura o botao antes de esconder o form: quem volta para revisar
             nao pode encontrar "Enviando..." e nem reenviar sem querer. */
          restaurar(rotulo);
          mostrarDone(true, dados);
          return;
        }
        if (r.http === 422 && r.dados && r.dados.erro === 'campos') {
          restaurar(rotulo);
          limparErros();
          marcarErros(r.dados.campos || []);
          dizer(api.mensagemDeErro(r.dados.campos || [], dados.ddi));
          return;
        }
        if (r.http === 419) {
          /* A sessao virou. Joga fora o token guardado, busca outro e pede
             para o visitante mandar de novo. */
          restaurar(rotulo);
          api.esquecerToken();
          garantirToken();
          dizer('A página ficou aberta tempo demais. Toque em enviar de novo.');
          return;
        }
        restaurar(rotulo);
        mostrarDone(false, dados);
      })
      .catch(function () {
        restaurar(rotulo);
        mostrarDone(false, dados);
      });
  }

  function enviar() {
    preencherOcultos();

    var fd = new FormData(form);
    var dados = dadosDoForm(fd);
    limparErros();

    var ruins = api.validar(dados);
    if (ruins.length) {
      marcarErros(ruins);
      dizer(api.mensagemDeErro(ruins, dados.ddi));
      return;
    }

    /* Sem token o envio voltaria 419. Mostra o erro aqui e tenta buscar de
       novo, para o visitante entender e poder repetir. */
    if (!String(fd.get('csrf') || '')) {
      dizer('Não deu pra preparar o envio agora. Tente de novo em alguns segundos.');
      garantirToken();
      return;
    }

    /* O servidor recusa envio abaixo de 3 segundos. Em vez de perder o lead de
       quem digitou rapido, espera o resto do tempo e manda. */
    var falta = TEMPO_MINIMO_MS - (Date.now() - abertoEm);
    if (falta > 0) {
      if (botao) {
        botao.disabled = true;
        botao.textContent = 'Enviando...';
      }
      setTimeout(function () {
        if (botao) botao.disabled = false;
        postar(fd, dados);
      }, falta + 150);
      return;
    }

    postar(fd, dados);
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    enviar();
  });

  preencherOcultos();

  if (embutido) {
    /* Formulario embutido: aberto desde o carregamento. O time-trap conta a
       partir daqui e o token vem agora, nao num clique. */
    garantirToken();
    return;
  }

  /* Marca a hora de abertura para o time-trap e busca o token. O main.js
     continua abrindo o modal normalmente. */
  document.addEventListener('click', function (ev) {
    var abridor = ev.target && ev.target.closest ? ev.target.closest('[data-quote-open]') : null;
    if (!abridor) return;
    abertoEm = Date.now();
    setTimeout(function () {
      preencherOcultos();
      garantirToken();
    }, 0);
  }, true);
})();
