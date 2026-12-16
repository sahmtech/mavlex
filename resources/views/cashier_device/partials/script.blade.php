<script type="text/javascript">
    $(document).ready(function () {
        var $list = $('#cashier_devices_list');
        var $form = $('#cashier_device_form');
        var $modal = $('#cashier_device_modal');
        var wrong = @json(__('cashier_devices.something_wrong'));

        function load() {
            $list.load($list.data('url'));
        }

        function send(url, method, data, done) {
            $.ajax({ url: url, method: method, data: data, dataType: 'json' })
                .done(function (result) {
                    if (result.success) {
                        toastr.success(result.msg);
                        if (done) { done(); }
                        load();
                    } else {
                        toastr.error(result.msg);
                    }
                })
                .fail(function () { toastr.error(wrong); })
                .always(function () { $form.find('[type=submit]').prop('disabled', false); });
        }

        function open(title, url, method, name, location) {
            $form.data({ url: url, method: method });
            $modal.find('.modal-title').text(title);
            $('#cashier_device_name').val(name);
            $('#cashier_device_location').val(location);
            $modal.modal('show');
        }

        load();

        $('#cashier_device_add').on('click', function () {
            var $options = $('#cashier_device_location option[value!=""]');
            open(@json(__('cashier_devices.add')), $(this).data('url'), 'POST', '', $options.length === 1 ? $options.val() : '');
        });

        $list.on('click', '.cashier-device-edit', function () {
            var $button = $(this);
            open(@json(__('cashier_devices.edit')), $button.data('url'), 'PUT', $button.attr('data-name'), $button.data('location'));
        });

        $form.on('submit', function (e) {
            e.preventDefault();
            $form.find('[type=submit]').prop('disabled', true);
            send($form.data('url'), $form.data('method'), $form.serialize(), function () { $modal.modal('hide'); });
        });

        $list.on('click', '.cashier-device-action', function () {
            var $button = $(this);
            swal({ title: LANG.sure, text: $button.data('text') || '', icon: 'warning', buttons: true, dangerMode: true })
                .then(function (ok) {
                    if (ok) { send($button.data('url'), $button.data('method') || 'POST', {}); }
                });
        });

        if (window.location.hash === '#cashier_devices') {
            $('a[href="#cashier_devices"]').tab('show');
        }
    });
</script>
