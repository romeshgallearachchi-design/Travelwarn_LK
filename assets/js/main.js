document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.alert-dismissible').forEach(function (alertBox) {
        setTimeout(function () {
            bootstrap.Alert.getOrCreateInstance(alertBox).close();
        }, 6000);

    document.querySelectorAll('textarea[data-counter]').forEach(function (t) {
        var out = document.getElementById(t.getAttribute('data-counter'));
        function update() { out.textContent = t.value.length; }
        t.addEventListener('input', update);
        update();
    });

    });

    var reportModal = document.getElementById('reportModal');
    if (reportModal) {
        reportModal.addEventListener('show.bs.modal', function (ev) {
            var btn = ev.relatedTarget;
            document.getElementById('reportUserId').value = btn.getAttribute('data-user-id');
            document.getElementById('reportUserName').textContent = btn.getAttribute('data-user-name');
        });
    }

    var loginModal = document.getElementById('loginModal');
    if (loginModal) {
        loginModal.addEventListener('show.bs.modal', function (ev) {
            var next = ev.relatedTarget.getAttribute('data-next');
            loginModal.querySelectorAll('[data-base]').forEach(function (a) {
                a.href = a.getAttribute('data-base') + '?next=' + encodeURIComponent(next);
            });
        });
    }

    document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });

    document.querySelectorAll('input[name="check_in"]').forEach(function (ci) {
        var co = ci.form.querySelector('input[name="check_out"]');
        if (!co) return;
        function sync() {
            if (!ci.value) return;
            var d = new Date(ci.value + 'T00:00:00');
            d.setDate(d.getDate() + 1);
            var min = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            co.min = min;
            if (co.value && co.value < min) co.value = min;
        }
        ci.addEventListener('change', sync);
        sync();
    });
});