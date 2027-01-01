<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const COLUMNS = [
        'structural_type' => 'text',
        'structural_type_other' => 'text',
        'urgency' => 'text',
        'structural_access_rt_femoral' => 'boolean',
        'structural_access_lt_femoral' => 'boolean',
        'structural_access_rt_radial' => 'boolean',
        'structural_access_lt_radial' => 'boolean',
        'structural_access_rt_internal_jugular' => 'boolean',
        'structural_access_lt_internal_jugular' => 'boolean',
        'structural_access_rt_subclavian' => 'boolean',
        'structural_access_lt_subclavian' => 'boolean',
        'structural_access_apical' => 'boolean',
        'structural_access_other_site' => 'boolean',
        'structural_access_other' => 'text',
        'anesthesia' => 'text',
        'imaging_guidance_fluoroscopy' => 'boolean',
        'imaging_guidance_tee' => 'boolean',
        'imaging_guidance_tte' => 'boolean',
        'imaging_guidance_ice' => 'boolean',
        'sheath_catheters' => 'text',
        'transseptal' => 'text',
        'transseptal_details' => 'text',
        'contrast_agent' => 'text',
        'contrast_agent_other' => 'text',
        'contrast_volume' => 'double',
        'fluoro_dose' => 'double',
        'fluoro_time' => 'double',
        'med_aspirin' => 'boolean',
        'med_heparin' => 'boolean',
        'med_clopidogrel' => 'boolean',
        'med_anticoagulant' => 'boolean',
        'med_protamine' => 'boolean',
        'heparin_dose' => 'double',
        'closure_device' => 'text',
        'closure_device_other' => 'text',
        'av_morphology' => 'text',
        'av_pre_area' => 'double',
        'av_post_area' => 'double',
        'av_pre_mean_gradient' => 'double',
        'av_post_mean_gradient' => 'double',
        'av_annulus' => 'double',
        'av_post_regurgitation' => 'text',
        'mv_pre_area' => 'double',
        'mv_post_area' => 'double',
        'mv_pre_gradient' => 'double',
        'mv_post_gradient' => 'double',
        'mv_pre_la' => 'double',
        'mv_post_la' => 'double',
        'mv_wilkins' => 'double',
        'mv_pre_mr' => 'text',
        'mv_post_mr' => 'text',
        'mv_clips' => 'double',
        'tv_pre_tr' => 'text',
        'tv_post_tr' => 'text',
        'tv_pre_rvsp' => 'double',
        'tv_post_rvsp' => 'double',
        'pv_pre_gradient' => 'double',
        'pv_post_gradient' => 'double',
        'pa_pre_mean' => 'double',
        'pa_post_mean' => 'double',
        'pa_treated_vessels' => 'text',
        'defect_location' => 'text',
        'defect_size' => 'double',
        'defect_stretched' => 'double',
        'defect_rims' => 'text',
        'defect_pre_qpqs' => 'double',
        'closure_residual_shunt' => 'text',
        'laa_morphology' => 'text',
        'laa_ostium' => 'double',
        'laa_depth' => 'double',
        'laa_thrombus' => 'text',
        'laa_seal' => 'text',
        'coa_location' => 'text',
        'coa_pre_diameter' => 'double',
        'coa_post_diameter' => 'double',
        'coa_pre_gradient' => 'double',
        'coa_post_gradient' => 'double',
        'peri_approach' => 'text',
        'peri_approach_other' => 'text',
        'peri_volume' => 'double',
        'peri_fluid' => 'text',
        'peri_catheter' => 'text',
        'balloon_name' => 'text',
        'balloon_size' => 'text',
        'balloon_pressure' => 'double',
        'device1_name' => 'text',
        'device1_size' => 'text',
        'device1_details' => 'text',
        'device2_name' => 'text',
        'device2_size' => 'text',
        'device2_details' => 'text',
        'post_balloon_name' => 'text',
        'post_balloon_size' => 'text',
        'post_balloon_pressure' => 'double',
        'other_interventions' => 'text',
        'procedure_result' => 'text',
        'failure_reason' => 'text',
        'recommendation' => 'text',
        'has_complications' => 'text',
        'comp_vascular_access' => 'boolean',
        'comp_hematoma' => 'boolean',
        'comp_major_bleeding' => 'boolean',
        'comp_transfusion' => 'boolean',
        'comp_tamponade' => 'boolean',
        'comp_pericardial_effusion' => 'boolean',
        'comp_dissection' => 'boolean',
        'comp_device_embolization' => 'boolean',
        'comp_residual_shunt_pvl' => 'boolean',
        'comp_conduction_block' => 'boolean',
        'comp_pacemaker' => 'boolean',
        'comp_cva_stroke' => 'boolean',
        'comp_tia' => 'boolean',
        'comp_coronary_obstruction' => 'boolean',
        'comp_cardiogenic_shock' => 'boolean',
        'comp_conversion_to_surgery' => 'boolean',
        'comp_cardiac_arrest_cpr' => 'boolean',
        'comp_death' => 'boolean',
        'complication_management' => 'text',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $column => $type) {
            // Fresh databases already include these fields through Procedures::createTable().
            if (! Schema::hasColumn('intervention_studies', $column)) {
                Schema::table('intervention_studies', function (Blueprint $table) use ($column, $type) {
                    match ($type) {
                        'double' => $table->double($column)->nullable(),
                        'boolean' => $table->boolean($column)->nullable(),
                        default => $table->text($column)->nullable(),
                    };
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::COLUMNS) as $column) {
            if (Schema::hasColumn('intervention_studies', $column)) {
                Schema::table('intervention_studies', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
