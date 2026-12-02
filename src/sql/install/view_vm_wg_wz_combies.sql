delimiter;

CREATE OR REPLACE VIEW `view_vm_wg_wz_combies` AS
select
    `wg`.`id` AS `wg_id`,
    `wg`.`name` AS `wg_name`,
    `wz`.`id` AS `wz_id`,
    `wz`.`name` AS `wz_name`,
    `sz`.`id` AS `sz_id`,
    `sz`.`name` AS `sz_name`
from
    (
        (
            `wahlgruppe` `wg`
            join `stimmzettel` `sz` on(`sz`.`wahlgruppe` = `wg`.`id`)
        )
        join `wahlbezirk` `wz` on(`sz`.`wahlbezirk` = `wz`.`id`)
    )
where
    `wg`.`aktiv` = 1
    and `wz`.`aktiv` = 1
    and `sz`.`aktiv` = 1; 