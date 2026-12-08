{{-- Shared styles for the create / edit user forms --}}
<style>
    #userForm .form-select { text-transform: none; }
    .um-role-card {
        display: block; height: 100%; padding: 14px; cursor: pointer;
        border: 1.5px solid var(--bs-border-color, #dee2e6); border-radius: 10px;
        transition: all .15s ease; position: relative;
    }
    .um-role-card:hover { border-color: var(--bs-primary); }
    .um-role-icon { font-size: 22px; color: var(--bs-primary); display: block; margin-bottom: 6px; }
    .btn-check:checked + .um-role-card {
        border-color: var(--bs-primary); background: rgba(13, 110, 253, .06);
        box-shadow: 0 0 0 3px rgba(13, 110, 253, .12);
    }
    .btn-check:checked + .um-role-card::after {
        content: "\2713"; position: absolute; top: 8px; right: 10px;
        width: 20px; height: 20px; border-radius: 50%; background: var(--bs-primary); color: #fff;
        font-size: 12px; line-height: 20px; text-align: center;
    }
    .um-strength { height: 4px; background: #e9ecef; border-radius: 2px; overflow: hidden; }
    .um-strength > div { height: 100%; width: 0; transition: width .2s ease, background .2s ease; }
    .um-perm-list { max-height: 260px; overflow-y: auto; }
    .um-perm-list .form-check { padding-top: 4px; padding-bottom: 4px; }
    .um-assign-empty { border: 1.5px dashed var(--bs-border-color, #dee2e6); border-radius: 10px; }
</style>
