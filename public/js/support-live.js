/*
 * Live support tickets. The socket only says which ticket changed; the content is always read from Laravel,
 * so everything goes on by polling, only slower, when the socket server is down.
 * Starts on the pages whose header has the support link (data-support-live).
 */
(function ($) {
    var $link = $('[data-support-live]');
    if (!$link.length) {
        return;
    }
    var text = $link.data('text');
    var $team = $('[data-support-team]');
    var isTeam = false;
    var socket = null;
    var counts = null;
    var title = document.title;
    var seen = {};
    var retry = 2000;
    var $chat = $('#support-chat');
    var $list = $('#support-list');

    function online() {
        return !!(socket && socket.connected);
    }

    function badge($el, count) {
        $el.find('.support-count').text(count > 99 ? '99+' : count).toggle(count > 0);
    }

    function once(key) {
        // Several open tabs: one sound
        try {
            if (localStorage.getItem('support_alert') === key) {
                return false;
            }
            localStorage.setItem('support_alert', key);
        } catch (e) {}
        return true;
    }

    function alertUser(message, url, key) {
        var $toast = toastr.info(message);
        if (url && $toast) {
            $toast.css('cursor', 'pointer').on('click', function () { window.location = url; });
        }
        if (isTeam && once(key)) {
            var audio = document.getElementById('success-audio');
            var playing = audio && audio.play();
            if (playing && playing.catch) {
                playing.catch(function () {}); // The browser allows sounds only after a click on the page
            }
        }
    }

    function refresh() {
        return $.ajax({ url: $link.data('support-live'), dataType: 'json', global: false }).done(function (data) {
            isTeam = data.team;
            $team.toggle(isTeam);
            badge($link, data.unread);
            badge($team, data.awaiting);
            var total = data.unread + data.awaiting;
            document.title = (total ? '(' + total + ') ' : '') + title;
            // Without the socket, a higher number is the only sign of a new message
            if (counts !== null && !online() && !$chat.length) {
                if (data.awaiting > counts.awaiting) {
                    alertUser(text.team, $team.attr('href'), 'poll' + data.awaiting + Date.now());
                } else if (data.unread > counts.unread) {
                    alertUser(text.client, $link.attr('href'), '');
                }
            }
            counts = data;
        });
    }

    var later = {};
    function soon(name, callback) {
        clearTimeout(later[name]);
        later[name] = setTimeout(callback, 400);
    }

    function changed(event) {
        // A support employee is in two rooms and may receive the same event twice
        var key = event.ticket_id + '-' + event.type + '-' + event.message_id;
        if (seen[key]) {
            return;
        }
        seen[key] = true;
        soon('counts', refresh);
        soon('list', reloadList);
        var here = $chat.length && Number($chat.data('ticket')) === event.ticket_id;
        if (here) {
            loadMessages();
        }
        if (event.type !== 'message' && event.type !== 'created') {
            return;
        }
        var reading = here && !document.hidden;
        if (isTeam && !event.by_support && !reading) {
            alertUser(event.type === 'created' ? text.ticket : text.team, $team.data('ticket-url').replace('__ID__', event.ticket_id), key);
        } else if (!isTeam && event.by_support && !reading) {
            alertUser(text.client, $link.data('ticket-url').replace('__ID__', event.ticket_id), key);
        }
    }

    function reconnect() {
        // A new token each time: the old one may have expired
        setTimeout(function () {
            refresh().done(function (data) {
                if (data.socket && socket) {
                    socket.auth = { token: data.socket.token };
                    socket.connect();
                }
            }).fail(function (xhr) {
                if (xhr.status !== 401 && xhr.status !== 419) {
                    reconnect();
                }
            });
        }, retry);
        retry = Math.min(retry * 2, 60000);
    }

    function connect(data) {
        if (!data.socket) {
            return;
        }
        $.ajax({ url: $link.data('client'), dataType: 'script', cache: true, global: false }).done(function () {
            socket = io(data.socket.url, { auth: { token: data.socket.token }, reconnection: false, transports: ['websocket', 'polling'] });
            socket.on('ready', function () {
                retry = 2000;
                // What was missed while disconnected
                refresh();
                loadMessages();
                reloadList();
            });
            socket.on('support.ticket', changed);
            socket.on('connect_error', reconnect);
            socket.on('disconnect', reconnect);
        });
    }

    // ---- List of tickets ----
    var listLoading = false;
    function reloadList() {
        if (!$list.length || listLoading) {
            return;
        }
        listLoading = true;
        $.ajax({ url: window.location.href, dataType: 'html', global: false }).done(function (html) {
            var $new = $('<div>').append($.parseHTML(html)).find('#support-list');
            if ($new.length) {
                $list.html($new.html());
            }
        }).always(function () { listLoading = false; });
    }

    // ---- Conversation ----
    var $messages = $chat.find('.support-messages');
    var loading = false;
    var again = false;

    function lastId() {
        return Number($messages.children('[data-id]').last().data('id')) || 0;
    }

    function toBottom() {
        if ($messages.length) {
            $messages.scrollTop($messages[0].scrollHeight);
        }
    }

    function show(data, scroll) {
        // The answer to a sent message and the one to its event may bring the same message
        var last = lastId();
        var $new = $($.parseHTML(data.html || '')).filter('[data-id]').filter(function () { return Number($(this).data('id')) > last; });
        $messages.append($new);
        if (scroll && $new.length) {
            toBottom();
            $new.find('img').one('load', toBottom);
        }
        $('#support-status').html(data.status_html);
        var $status = $('#support-status-select');
        if (!$status.is(':focus')) {
            $status.val(data.status);
        }
    }

    function loadMessages() {
        if (!$chat.length) {
            return;
        }
        if (loading) {
            again = true;
            return;
        }
        loading = true;
        var box = $messages[0];
        var atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
        $.ajax({
            url: $chat.data('url'),
            data: { after_id: lastId(), seen: document.hidden ? 0 : 1 },
            dataType: 'json',
            cache: false,
            global: false
        }).done(function (data) {
            show(data, atBottom);
            soon('counts', refresh);
        }).always(function () {
            loading = false;
            if (again) {
                again = false;
                loadMessages();
            }
        });
    }

    function newUuid() {
        return 'xxxxxxxx-xxxx-4xxx-8xxx-xxxxxxxxxxxx'.replace(/x/g, function () {
            return Math.floor(Math.random() * 16).toString(16);
        });
    }

    var $form = $chat.find('form.support-reply');
    var uuid = newUuid();
    var sending = false;

    $form.on('submit', function (e) {
        e.preventDefault();
        var files = $form.find('[type=file]')[0];
        var $text = $form.find('textarea');
        if (sending || (!$.trim($text.val()) && !files.files.length)) {
            return;
        }
        sending = true;
        var $button = $form.find('[type=submit]').prop('disabled', true);
        $text.prop('readonly', true);
        var data = new FormData($form[0]);
        // The same id until it is saved, so sending again after a lost connection does not repeat the message
        data.set('uuid', uuid);
        data.set('after_id', lastId());
        $.ajax({ url: $form.attr('action'), method: 'POST', data: data, processData: false, contentType: false, dataType: 'json', global: false })
            .done(function (data) {
                uuid = newUuid();
                $form[0].reset();
                $form.find('.support-files').text('');
                show(data, true);
            })
            .fail(function (xhr) {
                var errors = xhr.responseJSON && xhr.responseJSON.errors;
                toastr.error(errors ? $.map(errors, function (list) { return list; }).join('<br>') : text.failed);
            })
            .always(function () {
                sending = false;
                $button.prop('disabled', false);
                $text.prop('readonly', false).trigger('focus');
            });
    });

    $form.find('textarea').on('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !e.originalEvent.isComposing) {
            e.preventDefault();
            $form.trigger('submit');
        }
    });

    $form.find('[type=file]').on('change', function () {
        $form.find('.support-files').text($.map(this.files, function (file) { return file.name; }).join('، '));
    });

    $('#copy-transcript').on('click', function () {
        var transcript = $(this).data('title');
        $messages.children('[data-id]').each(function () {
            var $item = $(this);
            transcript += '\n\n' + $.trim($item.data('time') + ' ' + $item.data('name')) + '\n' + $item.find('.support-body').text();
        });
        var done = function () { toastr.success(text.copied); };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(transcript).then(done);
            return;
        }
        var $area = $('<textarea readonly>').val(transcript).css({ position: 'fixed', opacity: 0 }).appendTo('body').trigger('select');
        document.execCommand('copy');
        $area.remove();
        done();
    });

    $(document).on('visibilitychange', function () {
        if (!document.hidden) {
            loadMessages();
        }
    });

    var ticks = 0;
    setInterval(function () {
        ticks++;
        var minute = ticks % 6 === 0;
        if (minute) {
            refresh();
        }
        if (minute || !online()) {
            loadMessages();
        }
        if (minute && !online()) {
            reloadList();
        }
    }, 10000);

    toBottom();
    refresh().done(connect);
})(jQuery);
