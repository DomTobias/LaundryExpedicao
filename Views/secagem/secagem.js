    const IC_EDIT   = `<img src="/Views/img/ic_edit_white.svg"  width="17" height="17" alt="Editar"   />`;
    const IC_DELETE = `<img src="/Views/img/ic_trash_white.svg" width="17" height="17" alt="Excluir"  />`;
    const IC_PRINT  = `<img src="/Views/img/ic_print_white.svg" width="17" height="17" alt="Imprimir" />`;

    const tbody           = document.getElementById('tableBody');
    const deleteOverlay   = document.getElementById('deleteOverlay');
    const deleteIdLabel   = document.getElementById('deleteIdLabel');
    const deleteCancelBtn = document.getElementById('deleteCancelBtn');
    const deleteConfirmBtn= document.getElementById('deleteConfirmBtn');
    let pendingDeleteId   = null;

    function renderRows(rows) {
      if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="7" class="td-state">Nenhum registro encontrado.</td></tr>`;
        return;
      }
      tbody.innerHTML = rows.map(r => `
        <tr>
          <td class="col-id">${r.id}</td>
          <td class="col-date">${r.data}</td>
          <td class="col-time">${r.hora}</td>
          <td><span class="tag">${r.secadora}</span></td>
          <td>${r.processo}</td>
          <td class="col-client">${r.operador}</td>
          <td>
            <div class="actions">
              <button class="action-btn edit"   data-id="${r.id}" title="Editar">${IC_EDIT}</button>
              <button class="action-btn delete" data-id="${r.id}" title="Excluir">${IC_DELETE}</button>
              <button class="action-btn print"  data-id="${r.id}" title="Imprimir">${IC_PRINT}</button>
            </div>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.action-btn.edit').forEach(btn =>
        btn.addEventListener('click', () => window.location.href = `/editarsecagem?id=${btn.dataset.id}`)
      );
      tbody.querySelectorAll('.action-btn.delete').forEach(btn =>
        btn.addEventListener('click', () => openDeleteModal(+btn.dataset.id))
      );
      tbody.querySelectorAll('.action-btn.print').forEach(btn =>
        btn.addEventListener('click', () => window.open(`/api/secagem/${btn.dataset.id}`, '_blank'))
      );
    }

    async function loadRows() {
      try {
        const res  = await fetch('/api/secagem');
        const json = await res.json();
        json.success
          ? renderRows(json.data)
          : (tbody.innerHTML = `<tr><td colspan="7" class="td-state error">${json.message}</td></tr>`);
      } catch {
        tbody.innerHTML = `<tr><td colspan="7" class="td-state error">Erro ao carregar dados.</td></tr>`;
      }
    }

    async function loadStats() {
      try {
        const today = new Date().toISOString().slice(0, 10);
        const res   = await fetch(`/api/secagem/stats?from=${today}&to=${today}`);
        const json  = await res.json();
        if (json.success) {
          document.getElementById('statTotal').textContent     = json.data.total_registros;
          document.getElementById('statSecadoras').textContent = json.data.total_secadoras;
          document.getElementById('statOperadores').textContent= json.data.total_operadores;
        }
      } catch { /* silencioso */ }
    }

    function openDeleteModal(id) {
      pendingDeleteId = id;
      deleteIdLabel.textContent = `#${id}`;
      deleteOverlay.classList.add('open');
    }

    deleteCancelBtn.addEventListener('click', () => { deleteOverlay.classList.remove('open'); pendingDeleteId = null; });
    deleteOverlay.addEventListener('click', e => { if (e.target === deleteOverlay) deleteCancelBtn.click(); });

    deleteConfirmBtn.addEventListener('click', async () => {
      if (!pendingDeleteId) return;
      deleteConfirmBtn.disabled = true;
      try {
        const res  = await fetch(`/api/secagem/${pendingDeleteId}`, { method: 'DELETE' });
        const json = await res.json();
        if (json.success) { deleteOverlay.classList.remove('open'); pendingDeleteId = null; loadRows(); loadStats(); }
        else alert('Erro: ' + json.message);
      } catch { alert('Erro de comunicação.'); }
      finally { deleteConfirmBtn.disabled = false; }
    });

    loadRows();
    loadStats();
