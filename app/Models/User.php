<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'mobile',
        'password',
        'region_id',      // NEW
        'warehouse_id',   // NEW
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    /**
     * Get the region this user is assigned to
     */
    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    /**
     * Get the warehouse this user is assigned to
     */
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Check if user is a Region Officer
     */
    /**
     * Region-level user: the Regional Manager role, or any other role set to
     * "Region level" in Roles & Permissions (RO Technical, RO Business, RO Engineer ...).
     */
    public function isRegionOfficer(): bool
    {
        if ($this->hasRole('region_officer')) {
            return true;
        }
        if ($this->hasAnyRole(['superadmin', 'admin', 'warehouse_officer'])) {
            return false;
        }

        return $this->dataScope() === 'region';
    }

    /**
     * Corporate office user (HOD Engineering / Technical / Business ...): a custom role with no
     * warehouse / region level. Works like the RO roles, but over every warehouse.
     */
    public function isCorporateOfficer(): bool
    {
        return !$this->hasAnyRole(['superadmin', 'admin', 'warehouse_officer', 'region_officer'])
            && $this->dataScope() === null
            && $this->roles->pluck('name')->diff(['user'])->isNotEmpty();
    }

    /** Not limited to one warehouse / region: superadmin, admin and corporate office roles. */
    public function seesAllWarehouses(): bool
    {
        return $this->hasAnyRole(['superadmin', 'admin']) || $this->isCorporateOfficer();
    }

    /** "warehouse" | "region" | null (all warehouses), from the user's role setting. */
    public function dataScope(): ?string
    {
        return $this->roles->pluck('scope')->filter()->first();
    }

    /**
     * Puts the user's region in the session (ro_region_id / ro_region_name / ro_frs_region_id),
     * read from users.region_id, so every region-scoped page filters the same way.
     */
    public function ensureRegionSession(): void
    {
        if (session('ro_region_name') || !$this->region_id) {
            return;
        }
        $name = \Illuminate\Support\Facades\DB::table('regions')->where('id', $this->region_id)->value('name');
        if (!$name) {
            return;
        }
        $frs = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')
            ->whereRaw('UPPER(TRIM(region_name)) = ?', [strtoupper(trim($name))])
            ->whereNotNull('frs_region_id')->value('frs_region_id');
        session(array_filter(['ro_region_id' => $this->region_id, 'ro_region_name' => $name, 'ro_frs_region_id' => $frs]));
    }

    /**
     * Check if user is a Warehouse Officer
     */
    public function isWarehouseOfficer(): bool
    {
        return $this->hasRole('warehouse_officer');
    }

    /**
     * Get accessible warehouses based on user role
     * 
     * This is the KEY method that enables role-based filtering
     */
    public function getAccessibleWarehouses()
    {
        // SuperAdmin and Admin: Full access to all warehouses
        if ($this->seesAllWarehouses()) {
            return Warehouse::with('region')->get();
        }

        // Region Officer: Only warehouses in their assigned region
        if ($this->isRegionOfficer() && $this->region_id) {
            return Warehouse::where('region_id', $this->region_id)
                ->with('region')
                ->get();
        }

        // Warehouse Officer: Only their specific warehouse
        if ($this->isWarehouseOfficer() && $this->warehouse_id) {
            return Warehouse::where('id', $this->warehouse_id)
                ->with('region')
                ->get();
        }

        // Default: No access
        return collect();
    }

    /**
     * Get accessible warehouse names (for filtering)
     */
    public function getAccessibleWarehouseNames(): array
    {
        return $this->getAccessibleWarehouses()
            ->pluck('warehouse')  // Your warehouse table uses 'warehouse' field for name
            ->toArray();
    }

    /**
     * Check if user has access to a specific warehouse
     */
    public function hasAccessToWarehouse(string $warehouseName): bool
    {
        return in_array($warehouseName, $this->getAccessibleWarehouseNames());
    }
}
