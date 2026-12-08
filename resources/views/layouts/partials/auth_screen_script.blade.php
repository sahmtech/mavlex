<script type="text/javascript">
    $(document).ready(function() {
        $('.change_lang').off('click').on('click', function() {
            window.location = @json(url()->current()) + '?lang=' + $(this).attr('value');
        });
        $('.login-reveal').off('click').on('click', function() {
            var input = document.getElementById($(this).attr('data-target'));
            if (!input) {
                return;
            }
            input.type = input.type === 'password' ? 'text' : 'password';
        });
    });
</script>
