/**
 * OUVIDORIA DIGITAL — admin/admin.js  [FEAT-04] · v1.0
 * Consome api/admin.php (protegido por requireGestor()) e monta os
 * gráficos com Chart.js, além da tabela de gestão de manifestações.
 */
$(function () {

  var statusLabels = { pendente: 'Pendente', em_analise: 'Em análise', resolvido: 'Resolvido', arquivado: 'Arquivado' };
  var categoriaLabels = {
    infraestrutura: 'Infraestrutura', ensino: 'Ensino', convivencia: 'Convivência',
    elogio: 'Elogio', sugestao: 'Sugestão', denuncia: 'Denúncia', outros: 'Outros'
  };
  var coresStatus = { pendente: '#F47920', em_analise: '#3b82f6', resolvido: '#16a34a', arquivado: '#64748B' };

  var paginaAtual = 1;
  var filtroStatusAtual = '';

  function esc(s) { return $('<span>').text(s || '').html(); }
  function fmtData(dt) {
    if (!dt) return '—';
    var d = new Date(dt.replace(' ', 'T'));
    return d.toLocaleDateString('pt-BR') + ' ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
  }

  /* ── Logout ─────────────────────────────────────────── */
  $('#navSairAdmin').on('click', function (e) {
    e.preventDefault();
    $.ajax({
      url: '../api/auth.php', method: 'POST', data: { action: 'logout' }, dataType: 'json',
      complete: function () {
        sessionStorage.removeItem('dw_user');
        window.location.href = '../login.html';
      }
    });
  });

  $('#navHamburger').on('click', function () {
    $('#navLinks').toggleClass('open');
    $(this).find('i').toggleClass('bi-list bi-x');
  });

  /* ── Visão geral (cards + gráficos) ────────────────── */
  function carregarVisaoGeral() {
    $.ajax({
      url: '../api/admin.php', method: 'POST', data: { action: 'visao_geral' }, dataType: 'json',
      success: function (res) {
        if (!res.sucesso) {
          if (res.acesso_negado) { window.location.href = '../manifestacao.html'; return; }
          if (res.nao_autenticado) { window.location.href = '../login.html'; return; }
          toast('Não foi possível carregar os dados do painel.', 'error');
          return;
        }

        var t = res.totais;
        $('#cardTotal').text(t.total);
        $('#cardPendentes').text(t.pendentes + t.em_analise);
        $('#cardResolvidas').text(t.resolvidas);
        $('#cardUrgentes').text(t.urgentes);
        $('#cardTempoMedio').text(t.media_horas != null ? t.media_horas + 'h' : '—');
        $('#cardUsuarios').text(t.total_usuarios);

        montarGraficoStatus(res.por_status);
        montarGraficoCategoria(res.por_categoria);
        montarGraficoEvolucao(res.evolucao);
        montarTopPerguntas(res.top_perguntas);
      },
      error: function () { toast('Erro de conexão com o servidor.', 'error'); }
    });
  }

  function montarGraficoStatus(dados) {
    var labels = dados.map(function (d) { return statusLabels[d.status] || d.status; });
    var valores = dados.map(function (d) { return parseInt(d.qtd, 10); });
    var cores = dados.map(function (d) { return coresStatus[d.status] || '#94A3B8'; });

    new Chart(document.getElementById('chartStatus'), {
      type: 'doughnut',
      data: { labels: labels, datasets: [{ data: valores, backgroundColor: cores, borderWidth: 0 }] },
      options: { plugins: { legend: { position: 'bottom', labels: { font: { family: 'Poppins', size: 11 } } } } }
    });
  }

  function montarGraficoCategoria(dados) {
    var labels = dados.map(function (d) { return categoriaLabels[d.categoria] || d.categoria; });
    var valores = dados.map(function (d) { return parseInt(d.qtd, 10); });

    new Chart(document.getElementById('chartCategoria'), {
      type: 'bar',
      data: { labels: labels, datasets: [{ data: valores, backgroundColor: '#008542', borderRadius: 6, maxBarThickness: 42 }] },
      options: {
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
      }
    });
  }

  function montarGraficoEvolucao(dados) {
    var labels = dados.map(function (d) {
      var partes = d.mes.split('-');
      var meses = ['Jan','Fev','Mar','Abr','Mai','Jun','Jul','Ago','Set','Out','Nov','Dez'];
      return meses[parseInt(partes[1], 10) - 1] + '/' + partes[0].slice(2);
    });
    var totais = dados.map(function (d) { return parseInt(d.total, 10); });
    var resolvidas = dados.map(function (d) { return parseInt(d.resolvidas, 10); });

    new Chart(document.getElementById('chartEvolucao'), {
      type: 'line',
      data: {
        labels: labels,
        datasets: [
          { label: 'Registradas', data: totais, borderColor: '#F47920', backgroundColor: 'rgba(244,121,32,.1)', tension: .35, fill: true },
          { label: 'Resolvidas', data: resolvidas, borderColor: '#008542', backgroundColor: 'rgba(0,133,66,.1)', tension: .35, fill: true }
        ]
      },
      options: {
        plugins: { legend: { position: 'bottom', labels: { font: { family: 'Poppins', size: 11 } } } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
      }
    });
  }

  function montarTopPerguntas(lista) {
    if (!lista || !lista.length) return;
    var $ul = $('#topPerguntasList').empty();
    lista.forEach(function (item) {
      $ul.append('<li><span>' + esc(item.pergunta) + '</span><span class="qtd">' + item.qtd + 'x</span></li>');
    });
    $('#topPerguntasCard').show();
  }

  /* ── Tabela de manifestações ────────────────────────── */
  function carregarManifestacoes() {
    $('#tbodyManifestacoes').html('<tr><td colspan="7" class="text-center text-muted py-4">Carregando...</td></tr>');

    $.ajax({
      url: '../api/admin.php', method: 'POST',
      data: { action: 'listar_manifestacoes', status: filtroStatusAtual, pagina: paginaAtual },
      dataType: 'json',
      success: function (res) {
        if (!res.sucesso) { toast('Erro ao carregar manifestações.', 'error'); return; }

        if (!res.manifestacoes.length) {
          $('#tbodyManifestacoes').html('<tr><td colspan="7" class="text-center text-muted py-4">Nenhuma manifestação encontrada.</td></tr>');
        } else {
          var linhas = res.manifestacoes.map(function (m) {
            return '<tr data-id="' + m.id + '">' +
              '<td><strong>' + esc(m.protocolo) + '</strong></td>' +
              '<td>' + esc(m.assunto) + '</td>' +
              '<td>' + (categoriaLabels[m.categoria] || esc(m.categoria)) + '</td>' +
              '<td>' + (parseInt(m.anonimo, 10) === 1 ? '<em>Anônimo</em>' : esc(m.solicitante || '—')) + '</td>' +
              '<td><span class="status-badge ' + m.status + '">' + (statusLabels[m.status] || m.status) + '</span></td>' +
              '<td>' + fmtData(m.criado_em) + '</td>' +
              '<td><button class="btn-editar-linha" data-protocolo="' + esc(m.protocolo) + '" data-status="' + m.status + '"><i class="bi bi-pencil"></i></button></td>' +
              '</tr>';
          }).join('');
          $('#tbodyManifestacoes').html(linhas);
        }

        montarPaginacao(res.pagina, res.total_paginas);
      },
      error: function () { toast('Erro de conexão com o servidor.', 'error'); }
    });
  }

  function montarPaginacao(atual, totalPaginas) {
    var $box = $('#adminPagination').empty();
    if (totalPaginas <= 1) return;
    for (var i = 1; i <= totalPaginas; i++) {
      var $b = $('<button>' + i + '</button>');
      if (i === atual) $b.addClass('active');
      $b.on('click', function () {
        paginaAtual = parseInt($(this).text(), 10);
        carregarManifestacoes();
      });
      $box.append($b);
    }
  }

  $('#filtroStatus').on('change', function () {
    filtroStatusAtual = $(this).val();
    paginaAtual = 1;
    carregarManifestacoes();
  });

  /* ── Modal de edição ────────────────────────────────── */
  var idEmEdicao = null;

  $('#tbodyManifestacoes').on('click', '.btn-editar-linha', function () {
    var $tr = $(this).closest('tr');
    idEmEdicao = $tr.data('id');
    $('#modalProtocolo').text($(this).data('protocolo'));
    $('#modalStatus').val($(this).data('status'));
    $('#modalResposta').val('');
    $('#modalOverlay').addClass('open');
  });

  $('#modalClose, #modalOverlay').on('click', function (e) {
    if (e.target.id === 'modalClose' || e.target.id === 'modalOverlay') {
      $('#modalOverlay').removeClass('open');
    }
  });

  $('#btnSalvarModal').on('click', function () {
    var $btn = $(this);
    btnLoad($btn, true);

    $.ajax({
      url: '../api/admin.php', method: 'POST',
      data: {
        action: 'atualizar_manifestacao',
        id: idEmEdicao,
        status: $('#modalStatus').val(),
        resposta: $('#modalResposta').val()
      },
      dataType: 'json',
      success: function (res) {
        btnLoad($btn, false);
        if (res.sucesso) {
          toast('Manifestação atualizada!', 'success');
          $('#modalOverlay').removeClass('open');
          carregarManifestacoes();
          carregarVisaoGeral();
        } else {
          toast(res.mensagem || 'Erro ao atualizar.', 'error');
        }
      },
      error: function () {
        btnLoad($btn, false);
        toast('Erro de conexão com o servidor.', 'error');
      }
    });
  });

  /* ── Init ───────────────────────────────────────────── */
  carregarVisaoGeral();
  carregarManifestacoes();
});
