<?php

namespace Modules\Accounting\Http\Controllers;

use App\BusinessLocation;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccTransMappingSettingAutoMigration;
use Modules\Accounting\Entities\AccountingMappingSettingAutoMigration;
use Modules\Accounting\Entities\CostCenter;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Modules\Accounting\Utils\AccountingUtil;
use Modules\Accounting\Utils\AutoPostingEngine;
use Yajra\DataTables\Facades\DataTables;

/**
 * Automatic posting rules ("الترحيل الآلي").
 *
 * Invoice rules (one per operation type) and payment rules (one per payment method) apply to all
 * branches. The posting itself is done by AutoPostingEngine.
 */
class AutomatedMigrationController extends Controller
{
    use AuthorizesAccounting;

    protected $util;

    protected $moduleUtil;

    protected $accountingUtil;

    public function __construct(Util $util, ModuleUtil $moduleUtil, AccountingUtil $accountingUtil)
    {
        $this->util = $util;
        $this->moduleUtil = $moduleUtil;
        $this->accountingUtil = $accountingUtil;
    }

    public function index()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.index_autoMigration', 'accounting.autoMigration']);

        if (request()->ajax()) {
            $rules = AccountingMappingSettingAutoMigration::where('business_id', $business_id)
                ->with('businessLocation')
                ->withCount('lines')
                ->when(request()->input('type_fillter') && request()->input('type_fillter') != 'all', function ($q) {
                    $q->where('type', request()->input('type_fillter'));
                })
                ->when(request()->input('active_fillter') !== null && request()->input('active_fillter') !== 'all', function ($q) {
                    $q->where('active', request()->input('active_fillter') == '1');
                })
                ->orderByRaw("FIELD(type, 'sell','sell_return','purchase','purchase_return','expense','opening_stock','stock_adjustment','payroll','opening_balance','payment')")
                ->orderBy('method');

            $can_edit = $this->accountingAllowed(['accounting.edit_autoMigration']);

            return DataTables::of($rules)
                ->addColumn('action', function ($row) use ($can_edit) {
                    $view = '<button type="button" class="btn btn-xs btn-info btn-modal" data-href="'.action([self::class, 'show'], [$row->id]).'" data-container="#view_rule_modal"><i class="fas fa-eye"></i> '.__('messages.view').'</button> ';
                    if (! $can_edit) {
                        return $view;
                    }
                    $edit = action([self::class, 'edit'], [$row->id]);
                    $toggle = action([self::class, 'active_toggle'], [$row->id]);
                    $html = $view.'<a href="'.$edit.'" class="btn btn-xs btn-primary"><i class="fas fa-edit"></i> '.__('messages.edit').'</a> ';
                    if ($row->active) {
                        $html .= '<a href="'.$toggle.'" class="btn btn-xs btn-default"><i class="fa fa-ban" style="color:#dc2626"></i> '.__('accounting::lang.deactivate').'</a>';
                    } else {
                        $html .= '<a href="'.$toggle.'" class="btn btn-xs btn-success"><i class="fa fa-check"></i> '.__('accounting::lang.activate').'</a>';
                    }

                    return $html;
                })
                ->editColumn('name', function ($row) {
                    $name = __('accounting::lang.'.$row->name);
                    if ($row->payment_status != AutoPostingEngine::RULE_KIND_ALL) {
                        $name .= ' <span class="label label-warning">'.__('accounting::lang.auto_rule_old_style').'</span>';
                    }

                    return $name;
                })
                ->editColumn('type', function ($row) {
                    return __('accounting::lang.autoMigration.'.$row->type);
                })
                ->editColumn('method', function ($row) {
                    return empty($row->method) ? '-' : e($this->methodLabel($row->business_id, $row->method));
                })
                ->addColumn('branch', function ($row) {
                    return $row->businessLocation->name ?? __('accounting::lang.all_branches');
                })
                ->addColumn('lines', function ($row) {
                    return $row->lines_count > 0
                        ? '<span class="label label-info">'.$row->lines_count.'</span>'
                        : '<span class="text-muted">'.__('accounting::lang.auto_rule_defaults_on_activation').'</span>';
                })
                ->editColumn('active', function ($row) {
                    return $row->active
                        ? '<span class="label label-success">'.__('accounting::lang.auto_rule_status_active').'</span>'
                        : '<span class="label label-default">'.__('accounting::lang.auto_rule_status_inactive').'</span>';
                })
                ->rawColumns(['action', 'name', 'lines', 'active'])
                ->make(true);
        }

        $rules_count = AccountingMappingSettingAutoMigration::where('business_id', $business_id)->count();
        $new_rules_count = AccountingMappingSettingAutoMigration::where('business_id', $business_id)
            ->where('payment_status', AutoPostingEngine::RULE_KIND_ALL)->count();
        $failures = DB::table('accounting_auto_posting_logs')->where('business_id', $business_id)
            ->orderByDesc('id')->limit(50)->get();
        $failures_count = DB::table('accounting_auto_posting_logs')->where('business_id', $business_id)->count();
        $can_edit = $this->accountingAllowed(['accounting.edit_autoMigration']);
        $can_create = $this->accountingAllowed(['accounting.create_autoMigration']);
        $fy = app(\App\Utils\BusinessUtil::class)->getCurrentFinancialYear($business_id);

        return view('accounting::AutomatedMigration.index', compact(
            'rules_count', 'new_rules_count', 'failures', 'failures_count', 'can_edit', 'can_create', 'fy'
        ));
    }

    protected function methodLabel($business_id, $method)
    {
        static $labels = [];
        if (! isset($labels[$business_id])) {
            $labels[$business_id] = $this->util->payment_types(null, false, $business_id);
        }

        return $labels[$business_id][$method] ?? $method;
    }

    /**
     * Manual rules of the old style are replaced by the default rules.
     */
    public function create()
    {
        return redirect()->action([self::class, 'index']);
    }

    public function store(Request $request)
    {
        return redirect()->action([self::class, 'index']);
    }

    public function create_deflute_auto_migration()
    {
        $this->authorizeAccounting(['accounting.create_autoMigration']);

        return view('accounting::AutomatedMigration.create_defulat');
    }

    /**
     * Imports the default rules (all branches). No branch is chosen anymore.
     */
    public function store_deflute_auto_migration(Request $request)
    {
        $this->authorizeAccounting(['accounting.create_autoMigration']);

        try {
            $created = DB::transaction(function () use ($request) {
                return $this->accountingUtil->deflute_auto_migration($request);
            });
            $output = ['success' => 1, 'msg' => __('accounting::lang.auto_rules_imported', ['count' => $created])];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => 0, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->route('automated-migration.index')->with('status', $output);
    }

    /**
     * Read-only view of a rule as journal entries.
     */
    public function show($id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.index_autoMigration', 'accounting.autoMigration']);

        if (! request()->ajax()) {
            return redirect()->action([self::class, 'index']);
        }

        $rule = AccountingMappingSettingAutoMigration::where('business_id', $business_id)
            ->with('businessLocation')->findOrFail($id);
        $is_payment = $rule->type == AutoPostingEngine::PAYMENT_TYPE;
        $is_new_style = $rule->payment_status == AutoPostingEngine::RULE_KIND_ALL;

        $lines = AccountingAccTransMappingSettingAutoMigration::where('mapping_setting_id', $rule->id)
            ->orderBy('journal_entry_number')->orderBy('id')->get();
        $is_preview = false;
        if ($lines->isEmpty() && $is_new_style) {
            $lines = app(AutoPostingEngine::class)->previewDefaultLines($rule);
            $is_preview = true;
        }
        $rule_entries = $lines->groupBy('journal_entry_number')->sortKeys();

        $account_ids = $lines->pluck('accounting_account_id')
            ->filter()->unique();
        $accounts = AccountingAccount::where('business_id', $business_id)->whereIn('id', $account_ids)
            ->get(['id', 'name', 'gl_code'])->keyBy('id');
        $cost_center_ids = $lines->pluck('cost_center_id')
            ->filter()->unique();
        $cost_centers = CostCenter::where('business_id', $business_id)->whereIn('id', $cost_center_ids)->get()
            ->mapWithKeys(fn ($c) => [$c->id => app()->getLocale() == 'ar' ? $c->ar_name : $c->en_name]);

        $method_label = $is_payment ? $this->methodLabel($business_id, $rule->method) : null;
        $can_edit = $this->accountingAllowed(['accounting.edit_autoMigration']);

        return view('accounting::AutomatedMigration.show', compact(
            'rule', 'is_payment', 'is_new_style', 'is_preview', 'rule_entries', 'accounts', 'cost_centers',
            'method_label', 'can_edit'
        ));
    }

    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.edit_autoMigration']);

        $mappingSetting = AccountingMappingSettingAutoMigration::where('business_id', $business_id)->findOrFail($id);
        $lines = AccountingAccTransMappingSettingAutoMigration::where('mapping_setting_id', $mappingSetting->id)
            ->orderBy('journal_entry_number')->orderBy('id')->get();

        $account_names = AccountingAccount::where('business_id', $business_id)
            ->whereIn('id', $lines->pluck('accounting_account_id')
                ->merge(collect((array) old('lines', []))->pluck('account_id'))
                ->filter()->unique()->values())
            ->get(['id', 'name', 'gl_code'])
            ->mapWithKeys(fn ($a) => [$a->id => $a->gl_code.' - '.$a->name]);

        $cost_centers = CostCenter::where('business_id', $business_id)->get()
            ->mapWithKeys(fn ($c) => [$c->id => $c->account_center_number.' - '.(app()->getLocale() == 'ar' ? $c->ar_name : $c->en_name)]);

        $is_payment = $mappingSetting->type == AutoPostingEngine::PAYMENT_TYPE;
        $amount_types = [];
        foreach ($is_payment ? ['payment_amount'] : array_diff(AutoPostingEngine::AMOUNT_TYPES, ['payment_amount', 'tax_amount', 'total_before_tax']) as $amount_type) {
            $amount_types[$amount_type] = __('accounting::lang.autoMigration.'.$amount_type);
        }
        $method_label = $is_payment ? $this->methodLabel($business_id, $mappingSetting->method) : null;

        return view('accounting::AutomatedMigration.edit', compact(
            'mappingSetting', 'lines', 'account_names', 'cost_centers', 'amount_types', 'is_payment', 'method_label'
        ));
    }

    public function update(Request $request, $id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.edit_autoMigration']);

        $mappingSetting = AccountingMappingSettingAutoMigration::where('business_id', $business_id)->findOrFail($id);
        $is_payment = $mappingSetting->type == AutoPostingEngine::PAYMENT_TYPE;

        $lines = [];
        $contact_lines = 0;
        foreach ((array) $request->input('lines', []) as $row) {
            $role = ($row['role'] ?? '') == AutoPostingEngine::ROLE_CONTACT ? AutoPostingEngine::ROLE_CONTACT : null;
            $account_id = ! empty($row['account_id']) ? (int) $row['account_id'] : null;
            if (empty($account_id) && empty($role)) {
                continue;
            }

            $type = in_array($row['type'] ?? '', ['debit', 'credit']) ? $row['type'] : null;
            $amount = $row['amount'] ?? null;
            $entry = (int) ($row['entry'] ?? 1) == 2 ? 2 : 1;
            $allowed_amounts = $is_payment ? ['payment_amount'] : AutoPostingEngine::AMOUNT_TYPES;
            if (empty($type) || ! in_array($amount, $allowed_amounts)) {
                return $this->backWithError(__('accounting::lang.auto_rule_invalid_line'));
            }

            if (! empty($account_id)) {
                try {
                    $this->accountingUtil->assertPostableAccount($business_id, $account_id);
                } catch (\InvalidArgumentException $e) {
                    return $this->backWithError($e->getMessage());
                }
            }

            $cost_center_id = ! empty($row['cost_center_id']) ? (int) $row['cost_center_id'] : null;
            if (! empty($cost_center_id) && ! CostCenter::where('business_id', $business_id)->where('id', $cost_center_id)->exists()) {
                return $this->backWithError(__('accounting::lang.cost_center_not_found_in_business'));
            }

            if ($role) {
                $contact_lines++;
            }

            $lines[] = [
                'journal_entry_number' => $entry,
                'accounting_account_id' => $account_id,
                'account_role' => $role,
                'type' => $type,
                'amount' => $amount,
                'cost_center_id' => $cost_center_id,
            ];
        }

        if (count($lines) < 2) {
            return $this->backWithError(__('accounting::lang.journal_error_min_lines'));
        }
        if ($contact_lines > 1 || ($is_payment && $contact_lines != 1)) {
            return $this->backWithError(__('accounting::lang.auto_rule_one_contact_line'));
        }
        if ($is_payment && count(array_filter($lines, fn ($l) => empty($l['account_role']))) != 1) {
            return $this->backWithError(__('accounting::lang.auto_rule_payment_lines'));
        }
        $errors = AutoPostingEngine::validateRuleLines($lines);
        if (! empty($errors)) {
            return $this->backWithError(implode(' ', $errors));
        }

        $user_id = request()->session()->get('user.id');
        DB::transaction(function () use ($mappingSetting, $lines, $business_id, $user_id) {
            AccountingAccTransMappingSettingAutoMigration::where('mapping_setting_id', $mappingSetting->id)->delete();
            foreach ($lines as $line) {
                AccountingAccTransMappingSettingAutoMigration::create($line + [
                    'business_id' => $business_id,
                    'mapping_setting_id' => $mappingSetting->id,
                    'sub_type' => 'auto_posting',
                    'created_by' => $user_id,
                    'operation_date' => now(),
                ]);
            }
        });

        return redirect()->route('automated-migration.index')->with('status', [
            'success' => 1,
            'msg' => __('lang_v1.updated_success'),
        ]);
    }

    protected function repostMessage(array $result)
    {
        $msg = __('accounting::lang.auto_repost_result', [
            'posted' => $result['posted'],
            'skipped' => $result['skipped'],
            'failed' => $result['failed'],
        ]);
        if (! empty($result['errors'])) {
            $msg .= ' '.implode(' | ', $result['errors']);
        }

        return $msg;
    }

    protected function backWithError($msg)
    {
        return redirect()->back()->withInput()->with('status', ['success' => 0, 'msg' => $msg]);
    }

    /**
     * Activating a rule without lines fills it with the default accounts of the chart.
     */
    public function active_toggle($id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.edit_autoMigration']);

        $mappingSetting = AccountingMappingSettingAutoMigration::where('business_id', $business_id)->findOrFail($id);

        if ($mappingSetting->active) {
            $mappingSetting->update(['active' => false]);

            return redirect()->route('automated-migration.index')->with('status', [
                'success' => 1,
                'msg' => __('accounting::lang.auto_rule_deactivated'),
            ]);
        }

        if ($mappingSetting->payment_status != AutoPostingEngine::RULE_KIND_ALL) {
            return redirect()->route('automated-migration.index')->with('status', [
                'success' => 0,
                'msg' => __('accounting::lang.auto_rule_old_style_help'),
            ]);
        }

        $engine = app(AutoPostingEngine::class);
        $user_id = request()->session()->get('user.id');
        $filled = DB::transaction(function () use ($engine, $mappingSetting, $user_id, $business_id) {
            AccountingUtil::createMissingContactLedgers($business_id);

            return $engine->applyDefaultLines($mappingSetting, $user_id);
        });

        $lines = AccountingAccTransMappingSettingAutoMigration::where('mapping_setting_id', $mappingSetting->id)->get();
        $errors = $lines->count() < 2
            ? [__('accounting::lang.auto_rule_no_default_accounts')]
            : AutoPostingEngine::validateRuleLines($lines->toArray());
        if (! empty($errors)) {
            return redirect()->action([self::class, 'edit'], [$mappingSetting->id])->with('status', [
                'success' => 0,
                'msg' => implode(' ', $errors),
            ]);
        }

        $mappingSetting->update(['active' => true]);

        return redirect()->route('automated-migration.index')->with('status', [
            'success' => 1,
            'msg' => $filled > 0
                ? __('accounting::lang.auto_rule_activated_with_defaults', ['count' => $filled])
                : __('accounting::lang.auto_rule_activated'),
        ]);
    }

    /**
     * Posts the operations and payments of a period that are not posted yet.
     */
    public function repost(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.edit_autoMigration']);

        try {
            $start = $this->util->uf_date($request->input('start_date'));
            $end = $this->util->uf_date($request->input('end_date'));
        } catch (\Exception $e) {
            $start = $end = null;
        }
        if (empty($start) || empty($end) || $start > $end) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => __('accounting::lang.transfer_invalid_date')]);
        }

        set_time_limit(0);
        $result = app(AutoPostingEngine::class)->repostRange($business_id, $start, $end);

        return redirect()->route('automated-migration.index')->with('status', [
            'success' => $result['failed'] == 0 ? 1 : 0,
            'msg' => $this->repostMessage($result),
        ]);
    }

    public function retry_failures()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.edit_autoMigration']);

        set_time_limit(0);
        $result = app(AutoPostingEngine::class)->retryFailures($business_id);

        return redirect()->route('automated-migration.index')->with('status', [
            'success' => $result['failed'] == 0 ? 1 : 0,
            'msg' => $this->repostMessage($result),
        ]);
    }

    public function delete_dialog($id)
    {
        $this->authorizeAccounting(['accounting.edit_autoMigration']);

        return view('accounting::AutomatedMigration.deleteDialog')->with(compact('id'));
    }

    public function destroy($id)
    {
        $this->authorizeAccounting(['accounting.edit_autoMigration']);

        $mappingSetting = AccountingMappingSettingAutoMigration::where('business_id', request()->session()->get('user.business_id'))->findOrFail($id);
        DB::transaction(function () use ($mappingSetting) {
            AccountingAccTransMappingSettingAutoMigration::where('mapping_setting_id', $mappingSetting->id)->delete();
            $mappingSetting->delete();
        });

        return redirect()->route('automated-migration.index')->with('status', [
            'success' => 1,
            'msg' => __('lang_v1.deleted_success'),
        ]);
    }

    public function destroy_acc_trans_mapping_setting($id)
    {
        $this->authorizeAccounting(['accounting.edit_autoMigration']);

        $acc_trans = AccountingAccTransMappingSettingAutoMigration::where('business_id', request()->session()->get('user.business_id'))->findOrFail($id);
        $acc_trans->delete();

        return redirect()->back()->with('status', [
            'success' => 1,
            'msg' => __('lang_v1.updated_success'),
        ]);
    }
}
