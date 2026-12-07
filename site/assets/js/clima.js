const widget = document.getElementById('widget-clima');

let currentLat = -26.3045;
let currentLon = -48.8487;
let currentNome = 'Joinville - SC';
let dadosClimaAtual = null;
let unidadeTemperatura = 'C';
const iconeFallback = './assets/img/clima/nublado-icon.png';

function converterTemperatura(valor, unidade = unidadeTemperatura) {
  const temperatura = Number(valor);
  if (!Number.isFinite(temperatura)) return 0;
  return unidade === 'F' ? Math.round((temperatura * 9 / 5) + 32) : temperatura;
}

function renderizarIcone(caminho, classe) {
  const caminhoValido = typeof caminho === 'string' &&
    /^\.\/assets\/img\/clima\/[a-zA-Z0-9_-]+\.(png|svg)$/.test(caminho);
  const src = caminhoValido ? caminho : iconeFallback;
  return `<img class="${classe}" src="${src}" alt="" aria-hidden="true" data-icone-clima>`;
}

async function obterNomeLocalidade(lat, lon) {
  try {
    const res = await fetch(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${lat}&longitude=${lon}&localityLanguage=pt`);
    const data = await res.json();
    const cidade = data.city || data.locality || data.principalSubdivision || 'Seu local';

    const estados = {
      'Acre': 'AC', 'Alagoas': 'AL', 'Amapá': 'AP', 'Amazonas': 'AM',
      'Bahia': 'BA', 'Ceará': 'CE', 'Distrito Federal': 'DF',
      'Espírito Santo': 'ES', 'Goiás': 'GO', 'Maranhão': 'MA',
      'Mato Grosso': 'MT', 'Mato Grosso do Sul': 'MS', 'Minas Gerais': 'MG',
      'Pará': 'PA', 'Paraíba': 'PB', 'Paraná': 'PR', 'Pernambuco': 'PE',
      'Piauí': 'PI', 'Rio de Janeiro': 'RJ', 'Rio Grande do Norte': 'RN',
      'Rio Grande do Sul': 'RS', 'Rondônia': 'RO', 'Roraima': 'RR',
      'Santa Catarina': 'SC', 'São Paulo': 'SP', 'Sergipe': 'SE', 'Tocantins': 'TO'
    };

    const estadoCompleto = data.principalSubdivision || '';
    const estado = data.principalSubdivisionCode && /^[A-Z]{2}$/.test(data.principalSubdivisionCode)
      ? data.principalSubdivisionCode
      : (estados[estadoCompleto] || '');

    return estado ? `${cidade} - ${estado}` : cidade;
  } catch {
    return 'Seu local';
  }
}

function formatarDia(dataStr) {
  const dias = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
  const d = new Date(dataStr + 'T12:00:00');
  return dias[d.getDay()];
}

function formatarHora(hora) {
  const partes = String(hora).split(':');
  return partes[0].padStart(2, '0') + ':00';
}

async function buscarCidades(query) {
  if (query.length < 3) return [];

  const url = `https://geocoding-api.open-meteo.com/v1/search?name=${encodeURIComponent(query)}&count=5&language=pt&format=json`;

  try {
    const res = await fetch(url);
    const data = await res.json();
    return data.results || [];
  } catch {
    return [];
  }
}

function mapearCodigoClima(codigo, isDay = true) {
  const base = './assets/img/clima/';

  const mapa = {
    0: ['Céu limpo', base + (isDay ? 'ceuLimpo-sol-icon.png' : 'ceuLimpo-lua-icon.png')],
    1: ['Predominantemente limpo', base + 'predominanteLimpo-icon.png'],
    2: ['Parcialmente nublado', base + 'parcialmenteNublado-icon.png'],
    3: ['Nublado', base + 'nublado-icon.png'],
    45: ['Neblina', base + 'nevoa-icon.png'],
    48: ['Nevoeiro', base + 'nevoa-icon.png'],
    51: ['Garoa leve', base + 'garoa-fraca-icon.png'],
    53: ['Garoa moderada', base + 'garoa-icon.png'],
    55: ['Garoa forte', base + 'garoa-forte-icon.png'],
    56: ['Garoa congelante leve', base + 'chuva-congelante-icon.png'],
    57: ['Garoa congelante forte', base + 'chuva-congelante-icon.png'],
    61: ['Chuva leve', base + 'chuva-fraca-icon.png'],
    63: ['Chuva moderada', base + 'chuva-icon.png'],
    65: ['Chuva forte', base + 'chuva-forte-icon.png'],
    66: ['Chuva congelante leve', base + 'chuva-congelante-icon.png'],
    67: ['Chuva congelante forte', base + 'chuva-congelante-icon.png'],
    71: ['Neve leve', base + 'neve-icon.png'],
    73: ['Neve moderada', base + 'neve-icon.png'],
    75: ['Neve forte', base + 'neve-forte-icon.png'],
    77: ['Grãos de neve', base + 'neve-icon.png'],
    80: ['Pancadas de chuva', base + (isDay ? 'solChuva-icon.png' : 'luaChuva-icon.png')],
    81: ['Pancadas moderadas', base + (isDay ? 'solChuva-icon.png' : 'luaChuva-icon.png')],
    82: ['Pancadas fortes', base + (isDay ? 'solChuva-icon.png' : 'luaChuva-icon.png')],
    85: ['Pancadas de neve leves', base + 'neve-icon.png'],
    86: ['Pancadas de neve fortes', base + 'neve-forte-icon.png'],
    95: ['Trovoada', base + 'trovoada-icon.png'],
    96: ['Trovoada com granizo', base + 'granizo-icon.png'],
    99: ['Trovoada com granizo', base + 'granizo-icon.png']
  };

  return mapa[codigo] || ['Tempo variável', base + 'nublado-icon.png'];
}

function adaptarDadosOpenMeteo(dados) {
  const atual = dados?.current;

  if (!atual || !Number.isFinite(Number(atual.temperature_2m))) {
    return null;
  }

  const isDay = Boolean(atual.is_day);
  const [desc, icone] = mapearCodigoClima(Number(atual.weather_code), isDay);

  const daily = (dados.daily?.time || []).map((data, i) => {
    const [descDia, iconeDia] = mapearCodigoClima(
      Number(dados.daily.weather_code?.[i]), true
    );

    return {
      data,
      desc: descDia,
      icone: iconeDia,
      tempMax: Math.round(Number(dados.daily.temperature_2m_max?.[i] ?? atual.temperature_2m)),
      tempMin: Math.round(Number(dados.daily.temperature_2m_min?.[i] ?? atual.temperature_2m)),
      precip: dados.daily.precipitation_probability_max?.[i] ?? null
    };
  });

  const horaAtualApi = String(atual.time || '').slice(0, 13);
  const tempos = dados.hourly?.time || [];

  let idxInicio = tempos.findIndex(
    t => String(t).slice(0, 13) >= horaAtualApi
  );

  if (idxInicio < 0) idxInicio = 0;

  const hourly = tempos.slice(idxInicio, idxInicio + 12).map((t, offset) => {
    const i = idxInicio + offset;

    const [, iconeHora] = mapearCodigoClima(
      Number(dados.hourly.weather_code?.[i]), true
    );

    return {
      hora: `${String(t).slice(11, 13) || '00'}:00`,
      temp: Math.round(Number(dados.hourly.temperature_2m?.[i] ?? atual.temperature_2m)),
      icone: iconeHora,
      precip: dados.hourly.precipitation_probability?.[i] ?? null,
      vento: Math.round(Number(dados.hourly.wind_speed_10m?.[i] ?? atual.wind_speed_10m ?? 0))
    };
  });

  return {
    temp: Math.round(Number(atual.temperature_2m)),
    sensacao: Math.round(Number(atual.apparent_temperature ?? atual.temperature_2m)),
    umidade: Number(atual.relative_humidity_2m ?? 0),
    vento: Math.round(Number(atual.wind_speed_10m ?? 0)),
    desc,
    icone,
    isDay,
    daily,
    hourly
  };
}

function climaValido(clima) {
  return Boolean(
    clima &&
    !clima.erro &&
    Number.isFinite(Number(clima.temp)) &&
    typeof clima.desc === 'string' &&
    typeof clima.icone === 'string'
  );
}

async function fetchComTimeout(url, tempoLimite = 10000) {
  const controller = new AbortController();
  const timeoutId = setTimeout(() => controller.abort(), tempoLimite);

  try {
    return await fetch(url, {
      signal: controller.signal,
    });
  } finally {
    clearTimeout(timeoutId);
  }
}

function lerBackupClima(chave) {
  try {
    const bruto = localStorage.getItem(chave);
    if (!bruto) return null;

    const registro = JSON.parse(bruto);

    if (!registro || !climaValido(registro.clima)) return null;

    // Não apresenta dados com mais de 24 horas.
    const idade = Date.now() - Number(registro.salvoEm);

    if (!Number.isFinite(idade) || idade < 0 || idade > 24 * 60 * 60 * 1000) {
      return null;
    }

    return registro.clima;

  } catch (erro) {
    console.warn('Não foi possível ler o backup do clima:', erro);
    return null;
  }
}

function salvarBackupClima(chave, clima) {
  try {
    localStorage.setItem(
      chave,
      JSON.stringify({
        clima,
        salvoEm: Date.now()
      })
    );
  } catch (erro) {
    console.warn('Não foi possível salvar o backup do clima:', erro);
  }
}
let requisicaoClimaId = 0;

async function renderizarClima(lat, lon, nomeCidade) {
  const idRequisicao = ++requisicaoClimaId;

  const chaveBackup = `clima_backup_${Number(lat).toFixed(2)}_${Number(lon).toFixed(2)}`;

  let clima = null;

  try {
    const urlPHP = `../api/clima.php?lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lon)}`;

    const res = await fetchComTimeout(urlPHP, 10000);

    if (res.ok) {
      const json = await res.json();

      if (climaValido(json)) {
        clima = json;
      } else {
        console.warn('PHP retornou dados inválidos.');
      }
    } else {
      console.warn('PHP retornou status:', res.status);
    }

  } catch (erro) {
    console.warn('Falha no clima.php:', erro);
  }

  if (idRequisicao !== requisicaoClimaId) return;

  if (!clima) {
    try {
      const parametros = new URLSearchParams({
        latitude: lat,
        longitude: lon,
        current: 'temperature_2m,apparent_temperature,relative_humidity_2m,weather_code,is_day,wind_speed_10m',
        daily: 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max',
        hourly: 'temperature_2m,weather_code,precipitation_probability,wind_speed_10m',
        timezone: 'auto',
        forecast_days: '7'
      });

      const urlDireta = `https://api.open-meteo.com/v1/forecast?${parametros}`;

      const resDireta = await fetchComTimeout(urlDireta, 12000);

      if (resDireta.ok) {
        const raw = await resDireta.json();

        clima = adaptarDadosOpenMeteo(raw);

        if (!climaValido(clima)) {
          clima = null;
        }

      } else {
        console.warn('Open-Meteo retornou status:', resDireta.status);
      }

    } catch (erro) {
      console.warn('Falha no fallback direto:', erro);
    }
  }

  if (idRequisicao !== requisicaoClimaId) return;

  if (!clima) {
    clima = lerBackupClima(chaveBackup);

    if (clima) {
      console.warn('Utilizando último clima salvo no navegador.');
    }
  } else {
    salvarBackupClima(chaveBackup, clima);
  }

  if (!clima || !climaValido(clima)) {
    widget.innerHTML = '<p>Clima indisponível no momento. Tente novamente mais tarde.</p>';
    return;
  }

  if (idRequisicao !== requisicaoClimaId) return;

  currentLat = lat;
  currentLon = lon;
  currentNome = nomeCidade;
  dadosClimaAtual = clima;

  if (!Array.isArray(clima.hourly) || clima.hourly.length === 0) {
    clima.hourly = Array.from({ length: 8 }, (_, i) => {
      const dataHora = new Date();
      dataHora.setHours(dataHora.getHours() + i);

      return {
        hora: `${String(dataHora.getHours()).padStart(2, '0')}:00`,
        temp: clima.temp,
        precip: 0,
        vento: clima.vento ?? 0
      };
    });
  }

  if (!Array.isArray(clima.daily) || clima.daily.length === 0) {
    clima.daily = Array.from({ length: 7 }, (_, i) => {
      const dataDia = new Date();
      dataDia.setDate(dataDia.getDate() + i);

      return {
        data: `${dataDia.getFullYear()}-${String(dataDia.getMonth() + 1).padStart(2, '0')}-${String(dataDia.getDate()).padStart(2, '0')}`,
        icone: clima.icone,
        tempMax: clima.temp,
        tempMin: clima.temp
      };
    });
  }

  // Monta HTML
  let html = `
    <div class="topo">
      <div class="localidade">
        <button type="button" class="seletor-local" id="botao-local" aria-label="Escolher região">
          <span class="pin">●</span>
          <strong>${nomeCidade}</strong>
          <span>- Escolher região</span>
          <span class="seta">▼</span>
        </button>

        <div class="busca-container" id="busca-container">
          <input type="text" id="input-busca" placeholder="Buscar outra cidade..." autocomplete="off">
          <div id="sugestoes" class="sugestoes"></div>
        </div>

        <div class="principal">
          <span class="icone">${renderizarIcone(clima.icone, 'imagem-icone-clima')}</span>

          <span class="temp" data-temperatura-celsius="${clima.temp}">
            ${converterTemperatura(clima.temp)}°
          </span>

          <div class="detalhes-atuais">
            <div class="conversor-temperatura" aria-label="Escolher unidade de temperatura">
              <button type="button" data-unidade="F"
                class="${unidadeTemperatura === 'F' ? 'ativa' : ''}"
                aria-pressed="${unidadeTemperatura === 'F'}">F</button>

              <span>|</span>

              <button type="button" data-unidade="C"
                class="${unidadeTemperatura === 'C' ? 'ativa' : ''}"
                aria-pressed="${unidadeTemperatura === 'C'}">C</button>
            </div>

            <div><strong>Umidade:</strong> ${clima.umidade}%</div>
            <div><strong>Vento:</strong> ${clima.vento ?? 0} km/h</div>
          </div>
        </div>
      </div>

      <div class="resumo-direita">
        <div class="titulo-clima">Clima</div>

        <div class="data-clima">
          ${new Date().toLocaleDateString('pt-BR', {
            weekday: 'long',
            day: '2-digit',
            month: 'long'
          })}
        </div>

        <div class="data-clima">${clima.desc}</div>
      </div>
    </div>

    <div class="abas-clima">
      <button type="button" class="aba-clima ativa" data-aba="temperatura">Temperatura</button>
      <button type="button" class="aba-clima" data-aba="chuva">Chuva</button>
      <button type="button" class="aba-clima" data-aba="vento">Vento</button>
    </div>

    <div class="conteudo-aba ativa" data-conteudo="temperatura">
      <div class="grafico-horas">
        <button type="button" class="seta-horario esquerda"
          data-direcao="-1" data-carrossel="temperatura"
          aria-label="Horários anteriores">‹</button>

        <div class="carrossel-horas" data-carrossel-area="temperatura">
          <div class="horas-container">
  `;

  clima.hourly.slice(0, 12).forEach(hora => {
    html += `
      <div class="hora-item">
        <span>${formatarHora(hora.hora)}</span>
        <span class="hora-temperatura" data-temperatura-celsius="${hora.temp}">
          ${converterTemperatura(hora.temp)}°
        </span>
      </div>
    `;
  });

  html += `
          </div>
        </div>

        <button type="button" class="seta-horario direita"
          data-direcao="1" data-carrossel="temperatura"
          aria-label="Próximos horários">›</button>
      </div>
    </div>

    <div class="conteudo-aba" data-conteudo="chuva">
      <div class="grafico-horas">
        <button type="button" class="seta-horario esquerda"
          data-direcao="-1" data-carrossel="chuva"
          aria-label="Horários anteriores">‹</button>

        <div class="carrossel-horas" data-carrossel-area="chuva">
          <div class="horas-container">
  `;

  clima.hourly.slice(0, 12).forEach(hora => {
    html += `
      <div class="hora-item">
        <span>${formatarHora(hora.hora)}</span>
        <span class="hora-temperatura">${hora.precip ?? 0}%</span>
      </div>
    `;
  });

  html += `
          </div>
        </div>

        <button type="button" class="seta-horario direita"
          data-direcao="1" data-carrossel="chuva"
          aria-label="Próximos horários">›</button>
      </div>
    </div>

    <div class="conteudo-aba" data-conteudo="vento">
      <div class="grafico-horas">
        <button type="button" class="seta-horario esquerda"
          data-direcao="-1" data-carrossel="vento"
          aria-label="Horários anteriores">‹</button>

        <div class="carrossel-horas" data-carrossel-area="vento">
          <div class="horas-container">

            ${clima.hourly.slice(0, 12).map(hora => `
              <div class="hora-item">
                <span>${formatarHora(hora.hora)}</span>
                <span class="hora-temperatura">${hora.vento ?? 0} km/h</span>
              </div>
            `).join('')}

          </div>
        </div>

        <button type="button" class="seta-horario direita"
          data-direcao="1" data-carrossel="vento"
          aria-label="Próximos horários">›</button>
      </div>
    </div>

    <div class="semana-container">
  `;

  clima.daily.slice(0, 7).forEach(dia => {
    html += `
      <div class="dia-item">
        <span class="dia-nome">${formatarDia(dia.data)}</span>

        <span class="dia-icone">
          ${renderizarIcone(dia.icone, 'imagem-icone-clima')}
        </span>

        <div class="dia-temp">
          <span class="temp-max" data-temperatura-celsius="${dia.tempMax}">
            ${converterTemperatura(dia.tempMax)}°
          </span>

          <span class="temp-min" data-temperatura-celsius="${dia.tempMin}">
            ${converterTemperatura(dia.tempMin)}°
          </span>
        </div>
      </div>
    `;
  });

  html += `</div>`;

  widget.innerHTML = html;

  widget.querySelectorAll('[data-icone-clima]').forEach(imagem => {
    imagem.addEventListener('error', () => {
      if (imagem.dataset.fallback === 'true') {
        imagem.hidden = true;
        return;
      }

      imagem.dataset.fallback = 'true';
      imagem.src = iconeFallback;
    });
  });

  configurarBusca();
}
function configurarBusca() {
  const input = document.getElementById('input-busca');
  const listaSugestoes = document.getElementById('sugestoes');
  const botaoLocal = document.getElementById('botao-local');
  const buscaContainer = document.getElementById('busca-container');

  if (!input || !listaSugestoes || !botaoLocal || !buscaContainer) {
    return;
  }

  let timeoutId = null;

  botaoLocal.addEventListener('click', (e) => {
    e.stopPropagation();

    buscaContainer.classList.toggle('aberto');

    if (buscaContainer.classList.contains('aberto')) {
      input.focus();
    }
  });

  input.addEventListener('input', (e) => {
    clearTimeout(timeoutId);

    const query = e.target.value.trim();

    if (query.length < 3) {
      listaSugestoes.style.display = 'none';
      return;
    }

    timeoutId = setTimeout(async () => {
      const resultados = await buscarCidades(query);

      if (resultados.length === 0) {
        listaSugestoes.style.display = 'none';
        return;
      }

      listaSugestoes.innerHTML = resultados.map(cidade => `
        <div
          data-lat="${cidade.latitude}"
          data-lon="${cidade.longitude}"
          data-nome="${cidade.name}${cidade.admin1 ? ' - ' + cidade.admin1 : ''}">
          ${cidade.name}${cidade.admin1 ? ' - ' + cidade.admin1 : ''}
          ${cidade.country ? ' (' + cidade.country + ')' : ''}
        </div>
      `).join('');

      listaSugestoes.style.display = 'block';

      listaSugestoes.querySelectorAll('div').forEach(item => {
        item.addEventListener('click', () => {
          const lat = parseFloat(item.dataset.lat);
          const lon = parseFloat(item.dataset.lon);
          const nome = item.dataset.nome;

          if (!Number.isFinite(lat) || !Number.isFinite(lon)) {
            return;
          }

          listaSugestoes.style.display = 'none';
          buscaContainer.classList.remove('aberto');

          renderizarClima(lat, lon, nome);
        });
      });

    }, 400);
  });

  document.addEventListener('click', (e) => {
    if (!e.target.closest('.busca-container') &&
        !e.target.closest('.seletor-local')) {
      listaSugestoes.style.display = 'none';
      buscaContainer.classList.remove('aberto');
    }
  });

  widget.querySelectorAll('.aba-clima').forEach(aba => {
    aba.addEventListener('click', () => {
      widget.querySelectorAll('.aba-clima').forEach(item => {
        item.classList.remove('ativa');
      });

      widget.querySelectorAll('.conteudo-aba').forEach(item => {
        item.classList.remove('ativa');
      });

      aba.classList.add('ativa');

      widget.querySelector(
        `[data-conteudo="${aba.dataset.aba}"]`
      )?.classList.add('ativa');
    });
  });

  widget.querySelectorAll('[data-unidade]').forEach(botao => {
    botao.addEventListener('click', () => {
      unidadeTemperatura = botao.dataset.unidade;

      widget.querySelectorAll('[data-unidade]').forEach(item => {
        const ativa = item.dataset.unidade === unidadeTemperatura;

        item.classList.toggle('ativa', ativa);
        item.setAttribute('aria-pressed', String(ativa));
      });

      widget.querySelectorAll('[data-temperatura-celsius]').forEach(item => {
        const celsius = Number(item.dataset.temperaturaCelsius);

        item.textContent = `${converterTemperatura(celsius)}°`;
      });
    });
  });

  widget.querySelectorAll('[data-direcao]').forEach(botao => {
    botao.addEventListener('click', () => {
      const carrossel = widget.querySelector(
        `[data-carrossel-area="${botao.dataset.carrossel}"]`
      );

      if (!carrossel) return;

      carrossel.scrollBy({
        left: Number(botao.dataset.direcao) * 216,
        behavior: 'smooth'
      });
    });
  });

  widget.querySelectorAll('.carrossel-horas').forEach(carrossel => {
    let arrastando = false;
    let inicioX = 0;
    let inicioScroll = 0;

    const trilho = carrossel.querySelector('.horas-container');

    if (!trilho) return;

    carrossel.addEventListener('pointerdown', (evento) => {
      // Não inicia arraste com o botão direito
      if (evento.button !== 0) return;

      arrastando = true;
      inicioX = evento.clientX;
      inicioScroll = carrossel.scrollLeft;

      trilho.classList.add('arrastando');

      carrossel.setPointerCapture(evento.pointerId);
    });

    carrossel.addEventListener('pointermove', (evento) => {
      if (!arrastando) return;

      carrossel.scrollLeft =
        inicioScroll - (evento.clientX - inicioX);
    });

    const finalizarArraste = (evento) => {
      if (!arrastando) return;

      arrastando = false;
      trilho.classList.remove('arrastando');

      if (carrossel.hasPointerCapture(evento.pointerId)) {
        carrossel.releasePointerCapture(evento.pointerId);
      }
    };

    carrossel.addEventListener('pointerup', finalizarArraste);
    carrossel.addEventListener('pointercancel', finalizarArraste);
    carrossel.addEventListener('lostpointercapture', () => {
      arrastando = false;
      trilho.classList.remove('arrastando');
    });
  });
}

async function iniciarWidget() {
  if (!widget) {
    console.error('Widget de clima não encontrado.');
    return;
  }

  try {
    const salvo = sessionStorage.getItem('user_geo');

    if (salvo) {
      const { lat, lon, cidade } = JSON.parse(salvo);

      if (
        Number.isFinite(Number(lat)) &&
        Number.isFinite(Number(lon))
      ) {
        if (!cidade || cidade === 'Seu local') {
          const nomeReal = await obterNomeLocalidade(lat, lon);

          sessionStorage.setItem(
            'user_geo',
            JSON.stringify({
              lat,
              lon,
              cidade: nomeReal
            })
          );

          renderizarClima(lat, lon, nomeReal);
        } else {
          renderizarClima(lat, lon, cidade);
        }

        return;
      }
    }
  } catch (erro) {
    console.warn('Não foi possível recuperar a localização:', erro);
  }

  if ('geolocation' in navigator) {
    navigator.geolocation.getCurrentPosition(
      async (pos) => {
        const lat = pos.coords.latitude;
        const lon = pos.coords.longitude;

        const cidade = await obterNomeLocalidade(lat, lon);

        try {
          sessionStorage.setItem(
            'user_geo',
            JSON.stringify({ lat, lon, cidade })
          );
        } catch (erro) {
          console.warn('Não foi possível salvar a localização:', erro);
        }

        renderizarClima(lat, lon, cidade);
      },

      () => {
        renderizarClima(
          -26.3045,
          -48.8487,
          'Joinville - SC'
        );
      },

      {
        timeout: 8000
      }
    );

  } else {
    renderizarClima(
      -26.3045,
      -48.8487,
      'Joinville - SC'
    );
  }
}

iniciarWidget();