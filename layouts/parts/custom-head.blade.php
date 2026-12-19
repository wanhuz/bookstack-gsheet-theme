@inject('headContent', 'BookStack\Theming\CustomHtmlHeadContentProvider')
{!! $headContent->forWeb() !!}

<style nonce="{{ $cspNonce }}">
{!! file_get_contents(theme_path('assets/google-sheet-integration.css')) !!}
</style>
<script nonce="{{ $cspNonce }}">
{!! file_get_contents(theme_path('assets/google-sheet-integration.js')) !!}
</script>

@php
    $path = request()->path();
    $gsheetTarget = null;
    if (preg_match('#^books/[^/]+$#', $path) && isset($book)) {
        $gsheetTarget = ['type' => 'book', 'id' => $book->id];
    } elseif (preg_match('#^books/[^/]+/chapter/[^/]+$#', $path) && isset($chapter)) {
        $gsheetTarget = ['type' => 'chapter', 'id' => $chapter->id];
    }
@endphp

@if($gsheetTarget && userCan('page-create', $gsheetTarget['type'] === 'book' ? $book : $chapter))
<style nonce="{{ $cspNonce }}">
.gsheet-dialog {
  border: 0;
  border-radius: 8px;
  padding: 24px;
  width: min(420px, 92vw);
  background: #fff;
  color: #222;
  box-shadow: 0 10px 40px rgba(0,0,0,.3);
}
.gsheet-dialog::backdrop { background: rgba(0,0,0,.5); }
.dark-mode .gsheet-dialog { background: #2b2b2b; color: #eee; }
.gsheet-form h3 { margin: 0 0 12px; }
.gsheet-form input { width: 100%; margin: 6px 0 12px; }
.gsheet-actions { display: flex; justify-content: flex-end; gap: 8px; }
</style>

<script nonce="{{ $cspNonce }}">
document.addEventListener('DOMContentLoaded', () => {
  const target = @json($gsheetTarget);
  const token = @json(csrf_token());

  // --- Sidebar button ---
  const btn = document.createElement('a');
  btn.href = '#';
  btn.className = 'icon-list-item';
  btn.innerHTML = '<span class="icon">@icon('add')</span><span>New Sheet</span>';

  // --- Dialog (built once) ---
  const dlg = document.createElement('dialog');
  dlg.className = 'gsheet-dialog';
  dlg.innerHTML = `
    <form method="dialog" class="gsheet-form">
      <h3>New Google Sheet</h3>
      <label for="gsheet-name">Sheet name</label>
      <input id="gsheet-name" type="text" maxlength="150" required autocomplete="off">
      <p class="gsheet-error text-neg" hidden></p>
      <div class="gsheet-actions">
        <button type="button" class="button outline" data-cancel>Cancel</button>
        <button type="submit" class="button" data-ok>Create</button>
      </div>
    </form>`;
  document.body.appendChild(dlg);

  const form = dlg.querySelector('form');
  const input = dlg.querySelector('#gsheet-name');
  const errorEl = dlg.querySelector('.gsheet-error');
  const okBtn = dlg.querySelector('[data-ok]');

  dlg.querySelector('[data-cancel]').addEventListener('click', () => dlg.close());

  btn.addEventListener('click', (e) => {
    e.preventDefault();
    input.value = '';
    errorEl.hidden = true;
    okBtn.disabled = false;
    okBtn.textContent = 'Create';
    dlg.showModal();
    input.focus();
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const name = input.value.trim();
    if (!name) return;

    okBtn.disabled = true;
    okBtn.textContent = 'Creating…';
    errorEl.hidden = true;

    try {
      const res = await fetch('/gsheet/create', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': token,
        },
        body: JSON.stringify({...target, name, return_path: location.pathname.slice(1)}),
      });
      const json = await res.json();

      if (json.connect) { location.href = json.connect; return; }
      if (json.url) { location.href = json.url; return; }
      throw new Error(json.error || json.message || 'Failed to create sheet');
    } catch (err) {
      errorEl.textContent = err.message;
      errorEl.hidden = false;
      okBtn.disabled = false;
      okBtn.textContent = 'Create';
    }
  });

  // --- Place the button after "New Chapter" ---
  const anchor = document.querySelector('.actions a[href$="/create-chapter"]');
  if (anchor) {
    anchor.insertAdjacentElement('afterend', btn);
  } else {
    document.querySelector('.actions .icon-list')?.appendChild(btn); // fallback
  }
});
</script>
@endif
