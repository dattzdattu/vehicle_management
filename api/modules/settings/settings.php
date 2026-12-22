<?php
// GET /settings , PUT /settings { "company_name": "...", "gps_interval_seconds": "30" }
function settings_handle($request_method)
{
    $org_id = org_id();
    if ($request_method === 'PUT') {
        $request_data = get_json_input();
        db_begin();
        foreach ($request_data as $setting_key => $setting_value) {
            if (!is_scalar($setting_value) || mb_strlen((string)$setting_value) > 500
                || !db_fetch_one('SELECT setting_key FROM system_settings WHERE organization_id = ? AND setting_key = ?', 'is', array($org_id, (string)$setting_key))) {
                validation_failed(array($setting_key => 'Unknown setting or invalid value'));
            }
            db_execute('UPDATE system_settings SET setting_value = ? WHERE organization_id = ? AND setting_key = ?', 'sis', array((string)$setting_value, $org_id, (string)$setting_key));
        }
        audit_log('update', 'system_settings', null, $request_data);
        db_commit();
    } elseif ($request_method !== 'GET') {
        fail(405, 'Method not allowed');
    }
    $settings = db_fetch_all('SELECT setting_key, setting_value FROM system_settings WHERE organization_id = ? ORDER BY setting_key', 'i', array($org_id));
    ok(array_column($settings, 'setting_value', 'setting_key'));
}
