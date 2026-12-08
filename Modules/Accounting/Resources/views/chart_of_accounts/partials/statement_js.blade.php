<script>
    // Statement with the balance before the period, the running balance and the period totals
    function init_statement_table(url, add_filters) {
        return $('#statement_table').DataTable({
            processing: true,
            serverSide: true,
            ordering: false,
            pageLength: 50,
            ajax: {
                url: url,
                data: function(d) {
                    add_filters(d);
                }
            },
            columns: [
                { data: 'operation_date', name: 'operation_date', searchable: false },
                { data: 'description', name: 'description' },
                { data: 'note', name: 'note' },
                { data: 'cost_center_name', name: 'cost_center_name' },
                { data: 'added_by', name: 'added_by' },
                { data: 'debit', name: 'debit', searchable: false },
                { data: 'credit', name: 'credit', searchable: false },
                { data: 'balance', name: 'balance', searchable: false }
            ],
            drawCallback: function() {
                var json = this.api().ajax.json() || {};
                var summary = json.summary || {};
                $('.st-opening').text(summary.opening || '-');
                $('.st-debit').text(summary.total_debit || '-');
                $('.st-credit').text(summary.total_credit || '-');
                $('.st-closing').text(summary.closing || '-');
            }
        });
    }
</script>
