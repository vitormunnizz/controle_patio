(() => {
  const flash = document.querySelector('[data-flash]');
  if (flash) window.setTimeout(() => flash.remove(), 5000);

  const kanbanHint = document.querySelector('[data-kanban-hint]');
  const mobileLayout = window.matchMedia('(max-width: 639px)');
  const updateKanbanHint = () => {
    if (kanbanHint) {
      kanbanHint.textContent = mobileLayout.matches
        ? 'Deslize para ver as etapas e use o seletor do cartão'
        : 'Arraste os cartões para mudar de etapa';
    }
  };
  updateKanbanHint();
  mobileLayout.addEventListener('change', updateKanbanHint);

  if (window.matchMedia('(min-width: 1024px)').matches) {
    document.querySelectorAll('.single-photo-panel').forEach((panel) => { panel.open = true; });
  }

  let draggedCard = null;
  document.querySelectorAll('[data-kanban-card]').forEach((card) => {
    card.addEventListener('dragstart', (event) => {
      draggedCard = card;
      event.dataTransfer?.setData('text/plain', card.dataset.vehicleId || '');
      if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
    });
    card.addEventListener('dragend', () => { draggedCard = null; });
  });

  document.querySelectorAll('[data-kanban-column]').forEach((column) => {
    column.addEventListener('dragover', (event) => event.preventDefault());
    column.addEventListener('drop', async (event) => {
      event.preventDefault();
      const card = draggedCard;
      if (!card) return;
      const destination = column.dataset.columnId;
      const vehicleId = card.dataset.vehicleId;
      if (!destination || !vehicleId || destination === card.dataset.statusId) return;
      const source = card.parentElement;
      const target = column.querySelector('[data-column-cards]');
      if (!source || !target) return;
      target.append(card);
      const response = await fetch('/api/status', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ veiculo_id: Number(vehicleId), status_id: Number(destination) }),
      }).catch(() => null);
      const result = response ? await response.json().catch(() => null) : null;
      if (!response?.ok || !result?.ok) {
        source.append(card);
        updateColumnCounts();
        window.alert(result?.mensagem || 'Não conseguimos mover o veículo. Tente novamente.');
        return;
      }
      card.dataset.statusId = destination;
      updateColumnCounts();
    });
  });

  document.querySelectorAll('[data-quick-status]').forEach((select) => {
    select.addEventListener('change', async () => {
      const card = select.closest('[data-kanban-card]');
      const source = card?.parentElement;
      const destination = select.value;
      const target = document.querySelector(`[data-kanban-column][data-column-id="${destination}"] [data-column-cards]`);
      if (!card || !source || !target) return;
      const previousStatus = card.dataset.statusId;
      const response = await fetch('/api/status', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ veiculo_id: Number(card.dataset.vehicleId), status_id: Number(destination) }),
      }).catch(() => null);
      const result = response ? await response.json().catch(() => null) : null;
      if (!response?.ok || !result?.ok) {
        select.value = previousStatus || '';
        window.alert(result?.mensagem || 'Não conseguimos mudar a etapa. Tente novamente.');
        return;
      }
      target.append(card);
      card.dataset.statusId = destination;
      updateColumnCounts();
    });
  });

  function updateColumnCounts() {
    document.querySelectorAll('[data-kanban-column]').forEach((column) => {
      const cards = column.querySelectorAll('[data-kanban-card]');
      const count = cards.length;
      const badge = column.querySelector('[data-column-count]');
      if (badge) badge.textContent = String(count);

      const emptyState = column.querySelector('[data-kanban-empty]');
      if (count > 0) {
        emptyState?.remove();
      } else if (!emptyState) {
        const container = column.querySelector('[data-column-cards]');
        if (!container) return;
        const message = document.createElement('p');
        message.className = 'single-kanban-empty';
        message.dataset.kanbanEmpty = '';
        message.textContent = 'Nenhum veículo nesta etapa';
        container.append(message);
      }
    });
  }

  document.querySelectorAll('[data-photo-input]').forEach((input) => {
    input.addEventListener('change', async () => {
      const file = input.files?.[0];
      const vehicleId = input.dataset.vehicleId;
      const button = input.closest('[data-upload-wrap]')?.querySelector('[data-upload-label]');
      if (!file || !vehicleId) return;
      if (button) button.textContent = 'Preparando foto…';
      try {
        const webp = await compressPhoto(file);
        const form = new FormData();
        form.append('veiculo_id', vehicleId);
        form.append('foto', webp, 'foto.webp');
        const response = await fetch('/api/photo-upload', { method: 'POST', body: form });
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.mensagem || 'Falha ao salvar.');
        window.location.reload();
      } catch (error) {
        window.alert(error instanceof Error ? error.message : 'Não conseguimos salvar a foto.');
        if (button) button.textContent = 'Adicionar foto';
      } finally {
        input.value = '';
      }
    });
  });

  async function compressPhoto(file) {
    const image = await createImageBitmap(file);
    let width = image.width;
    let height = image.height;
    const maxSide = 2400;
    if (Math.max(width, height) > maxSide) {
      const factor = maxSide / Math.max(width, height);
      width = Math.round(width * factor);
      height = Math.round(height * factor);
    }
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');
    if (!context) throw new Error('Não foi possível preparar a imagem.');
    for (let attempt = 0; attempt < 8; attempt += 1) {
      canvas.width = width;
      canvas.height = height;
      context.drawImage(image, 0, 0, width, height);
      for (const quality of [0.9, 0.82, 0.74, 0.66, 0.58]) {
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', quality));
        if (blob && blob.size <= 2 * 1024 * 1024) return blob;
      }
      width = Math.round(width * 0.82);
      height = Math.round(height * 0.82);
    }
    throw new Error('A foto ficou muito grande. Tente outra imagem.');
  }

  document.querySelectorAll('[data-delete-photo]').forEach((button) => {
    button.addEventListener('click', async () => {
      if (!window.confirm('Excluir esta foto permanentemente?')) return;
      const photoId = button.dataset.photoId;
      const vehicleId = button.dataset.vehicleId;
      const response = await fetch('/api/photo-delete', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ foto_id: Number(photoId), veiculo_id: Number(vehicleId) }),
      }).catch(() => null);
      const result = response ? await response.json().catch(() => null) : null;
      if (!response?.ok || !result?.ok) {
        window.alert(result?.mensagem || 'Não conseguimos remover a foto.');
        return;
      }
      button.closest('[data-photo-card]')?.remove();
    });
  });

  const zoom = document.querySelector('[data-photo-zoom]');
  if (zoom) {
    document.querySelectorAll('[data-zoom-src]').forEach((button) => {
      button.addEventListener('click', () => {
        const image = zoom.querySelector('img');
        if (!image) return;
        image.src = button.dataset.zoomSrc || '';
        zoom.hidden = false;
      });
    });
    const closeZoom = () => { zoom.hidden = true; };
    zoom.addEventListener('click', (event) => { if (event.target === zoom) closeZoom(); });
    zoom.querySelector('[data-close-zoom]')?.addEventListener('click', closeZoom);
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') closeZoom(); });
  }

  document.querySelectorAll('[data-signature]').forEach((canvas) => {
    const context = canvas.getContext('2d');
    if (!context) return;
    let drawing = false;
    const point = (event) => {
      const bounds = canvas.getBoundingClientRect();
      return { x: ((event.clientX - bounds.left) / bounds.width) * canvas.width, y: ((event.clientY - bounds.top) / bounds.height) * canvas.height };
    };
    canvas.addEventListener('pointerdown', (event) => {
      event.preventDefault();
      canvas.setPointerCapture(event.pointerId);
      const p = point(event);
      context.beginPath();
      context.moveTo(p.x, p.y);
      context.strokeStyle = '#12315b';
      context.lineWidth = 5;
      context.lineCap = 'round';
      context.lineJoin = 'round';
      drawing = true;
    });
    canvas.addEventListener('pointermove', (event) => {
      if (!drawing) return;
      const p = point(event);
      context.lineTo(p.x, p.y);
      context.stroke();
    });
    ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { drawing = false; }));
    document.querySelector('[data-clear-signature]')?.addEventListener('click', () => context.clearRect(0, 0, canvas.width, canvas.height));
  });

  document.querySelectorAll('[data-delete-vehicle]').forEach((button) => {
    button.addEventListener('click', () => {
      if (window.confirm('Atenção: isso excluirá o veículo e todas as fotos permanentemente. Deseja continuar?')) {
        button.closest('form')?.requestSubmit();
      }
    });
  });
})();
