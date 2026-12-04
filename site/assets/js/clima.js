    const widget = document.getElementById('widget-clima');

    // --- Estado ---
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

    // --- Funções auxiliares ---
    function formatarDia(dataStr) {
      const dias = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
      const d = new Date(dataStr + 'T12:00:00'); // evita problemas de fuso
      return dias[d.getDay()];
    }

    function formatarHora(hora) {
      const partes = String(hora).split(':');
      return partes[0].padStart(2, '0') + ':00';
    }

    // --- Busca de cidade (Geocodificação) ---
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

    // --- Renderização do widget ---
    async function renderizarClima(lat, lon, nomeCidade) {
      try {
        const res = await fetch(`../api/clima.php?lat=${lat}&lon=${lon}`);
        const clima = await res.json();

        if (clima.erro) {
          widget.innerHTML = '<p>Clima indisponível no momento.</p>';
          return;
        }

        // Atualiza estado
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
                <span class="temp" data-temperatura-celsius="${clima.temp}">${converterTemperatura(clima.temp)}°</span>
                <div class="detalhes-atuais">
                  <div class="conversor-temperatura" aria-label="Escolher unidade de temperatura">
                    <button type="button" data-unidade="F" class="${unidadeTemperatura === 'F' ? 'ativa' : ''}" aria-pressed="${unidadeTemperatura === 'F'}">F</button>
                    <span>|</span>
                    <button type="button" data-unidade="C" class="${unidadeTemperatura === 'C' ? 'ativa' : ''}" aria-pressed="${unidadeTemperatura === 'C'}">C</button>
                  </div>
                  <div><strong>Umidade:</strong> ${clima.umidade}%</div>
                  <div><strong>Vento:</strong> ${clima.vento ?? 0} km/h</div>
                </div>
              </div>
            </div>
            <div class="resumo-direita">
              <div class="titulo-clima">Clima</div>
              <div class="data-clima">${new Date().toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' })}</div>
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
              <button type="button" class="seta-horario esquerda" data-direcao="-1" data-carrossel="temperatura" aria-label="Horários anteriores">‹</button>
              <div class="carrossel-horas" data-carrossel-area="temperatura">
                <div class="horas-container">
        `;

        clima.hourly.slice(0, 12).forEach(hora => {
          html += `
                <div class="hora-item">
                  <span>${formatarHora(hora.hora)}</span>
                  <span class="hora-temperatura" data-temperatura-celsius="${hora.temp}">${converterTemperatura(hora.temp)}°</span>
                </div>
          `;
        });

        html += `
                </div>
              </div>
              <button type="button" class="seta-horario direita" data-direcao="1" data-carrossel="temperatura" aria-label="Próximos horários">›</button>
            </div>
          </div>
          <div class="conteudo-aba" data-conteudo="chuva">
            <div class="grafico-horas">
              <button type="button" class="seta-horario esquerda" data-direcao="-1" data-carrossel="chuva" aria-label="Horários anteriores">‹</button>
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
              <button type="button" class="seta-horario direita" data-direcao="1" data-carrossel="chuva" aria-label="Próximos horários">›</button>
            </div>
          </div>
          <div class="conteudo-aba" data-conteudo="vento">
            <div class="grafico-horas">
              <button type="button" class="seta-horario esquerda" data-direcao="-1" data-carrossel="vento" aria-label="Horários anteriores">‹</button>
              <div class="carrossel-horas" data-carrossel-area="vento">
                <div class="horas-container">
                ${clima.hourly.slice(0, 12).map(hora => `
                  <div class="hora-item">
                    <span>${formatarHora(hora.hora)}</span>
                    <span class="hora-temperatura">${hora.vento ?? 0} km/h</span>
                  </div>`).join('')}
                </div>
              </div>
              <button type="button" class="seta-horario direita" data-direcao="1" data-carrossel="vento" aria-label="Próximos horários">›</button>
            </div>
          </div>
          <div class="semana-container">
        `;

        clima.daily.slice(0, 7).forEach(dia => {
          html += `
            <div class="dia-item">
              <span class="dia-nome">${formatarDia(dia.data)}</span>
              <span class="dia-icone">${renderizarIcone(dia.icone, 'imagem-icone-clima')}</span>
              <div class="dia-temp">
                <span class="temp-max" data-temperatura-celsius="${dia.tempMax}">${converterTemperatura(dia.tempMax)}°</span>
                <span class="temp-min" data-temperatura-celsius="${dia.tempMin}">${converterTemperatura(dia.tempMin)}°</span>
              </div>
            </div>
          `;
        });

        html += `</div>`;

        widget.innerHTML = html;

        widget.querySelectorAll('[data-icone-clima]').forEach((imagem) => {
          imagem.addEventListener('error', () => {
            if (imagem.dataset.fallback === 'true') {
              imagem.hidden = true;
              return;
            }
            imagem.dataset.fallback = 'true';
            imagem.src = iconeFallback;
          });
        });

        // Configura eventos de busca
        configurarBusca();

      } catch (e) {
        console.error(e);
        widget.innerHTML = '<p>Erro ao carregar o clima.</p>';
      }
    }

    // --- Configura a busca de cidades ---
    function configurarBusca() {
      const input = document.getElementById('input-busca');
      const listaSugestoes = document.getElementById('sugestoes');
      const botaoLocal = document.getElementById('botao-local');
      const buscaContainer = document.getElementById('busca-container');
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
            <div data-lat="${cidade.latitude}" data-lon="${cidade.longitude}" data-nome="${cidade.name}${cidade.admin1 ? ' - ' + cidade.admin1 : ''}">
              ${cidade.name}${cidade.admin1 ? ' - ' + cidade.admin1 : ''}${cidade.country ? ' (' + cidade.country + ')' : ''}
            </div>
          `).join('');

          listaSugestoes.style.display = 'block';

          // Evento de clique nas sugestões
          listaSugestoes.querySelectorAll('div').forEach(item => {
            item.addEventListener('click', () => {
              const lat = parseFloat(item.dataset.lat);
              const lon = parseFloat(item.dataset.lon);
              const nome = item.dataset.nome;
              listaSugestoes.style.display = 'none';
              renderizarClima(lat, lon, nome);
            });
          });
        }, 400);
      });

      // Fecha sugestões ao clicar fora
      document.addEventListener('click', (e) => {
        if (!e.target.closest('.busca-container')) {
          listaSugestoes.style.display = 'none';
          buscaContainer.classList.remove('aberto');
        }
      });

      document.querySelectorAll('.aba-clima').forEach(aba => {
        aba.addEventListener('click', () => {
          document.querySelectorAll('.aba-clima').forEach(item => item.classList.remove('ativa'));
          document.querySelectorAll('.conteudo-aba').forEach(item => item.classList.remove('ativa'));
          aba.classList.add('ativa');
          document.querySelector(`[data-conteudo="${aba.dataset.aba}"]`)?.classList.add('ativa');
        });
      });

      document.querySelectorAll('[data-unidade]').forEach(botao => {
        botao.addEventListener('click', () => {
          unidadeTemperatura = botao.dataset.unidade;

          document.querySelectorAll('[data-unidade]').forEach(item => {
            const ativa = item.dataset.unidade === unidadeTemperatura;
            item.classList.toggle('ativa', ativa);
            item.setAttribute('aria-pressed', String(ativa));
          });

          document.querySelectorAll('[data-temperatura-celsius]').forEach(item => {
            const celsius = Number(item.dataset.temperaturaCelsius);
            item.textContent = `${converterTemperatura(celsius)}°`;
          });
        });
      });

      document.querySelectorAll('[data-direcao]').forEach(botao => {
        botao.addEventListener('click', () => {
          const carrossel = document.querySelector(`[data-carrossel-area="${botao.dataset.carrossel}"]`);
          if (!carrossel) return;
          carrossel.scrollBy({
            left: Number(botao.dataset.direcao) * 216,
            behavior: 'smooth'
          });
        });
      });

      document.querySelectorAll('.carrossel-horas').forEach(carrossel => {
        let arrastando = false;
        let inicioX = 0;
        let inicioScroll = 0;
        const trilho = carrossel.querySelector('.horas-container');

        carrossel.addEventListener('pointerdown', (evento) => {
          arrastando = true;
          inicioX = evento.clientX;
          inicioScroll = carrossel.scrollLeft;
          trilho.classList.add('arrastando');
          carrossel.setPointerCapture(evento.pointerId);
        });

        carrossel.addEventListener('pointermove', (evento) => {
          if (!arrastando) return;
          carrossel.scrollLeft = inicioScroll - (evento.clientX - inicioX);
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
      });
    }

    // --- Inicialização ---
    async function iniciarWidget() {
      // Tenta usar a localização salva na sessão
      const salvo = sessionStorage.getItem('user_geo');
      if (salvo) {
        const { lat, lon, cidade } = JSON.parse(salvo);
        if (!cidade || cidade === 'Seu local') {
          const nomeReal = await obterNomeLocalidade(lat, lon);
          sessionStorage.setItem('user_geo', JSON.stringify({ lat, lon, cidade: nomeReal }));
          renderizarClima(lat, lon, nomeReal);
        } else {
          renderizarClima(lat, lon, cidade);
        }
        return;
      }

      // Tenta obter a geolocalização do navegador
      if ('geolocation' in navigator) {
        navigator.geolocation.getCurrentPosition(
          async (pos) => {
            const lat = pos.coords.latitude;
            const lon = pos.coords.longitude;
            const cidade = await obterNomeLocalidade(lat, lon);
            sessionStorage.setItem('user_geo', JSON.stringify({ lat, lon, cidade }));
            renderizarClima(lat, lon, cidade);
          },
          () => {
            // Fallback para Joinville
            renderizarClima(-26.3045, -48.8487, 'Joinville - SC');
          },
          { timeout: 8000 }
        );
      } else {
        renderizarClima(-26.3045, -48.8487, 'Joinville - SC');
      }
    }

    iniciarWidget();
