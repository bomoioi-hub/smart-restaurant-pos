@unless (auth()->user()->hasPermission($permission))
    <div class="border rounded p-2 bg-light mt-2">
        <div class="small fw-semibold mb-1"><i class="bi bi-shield-lock"></i> Persetujuan manager</div>
        <div class="row g-2">
            <div class="col-6"><input class="form-control form-control-sm" name="approver_username" placeholder="Username manager" autocomplete="off" required></div>
            <div class="col-6"><input class="form-control form-control-sm" name="approver_pin" type="password" inputmode="numeric" placeholder="PIN" autocomplete="off" required></div>
        </div>
    </div>
@endunless
