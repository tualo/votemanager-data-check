delimiter ;
create or replace view view_vm_wg_css as 
select 
    wg_id,
    wg_name,
    count(*) x
from view_vm_wg_wz_combies
group by wg_id;