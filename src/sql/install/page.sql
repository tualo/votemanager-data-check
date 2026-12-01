delimiter ;

insert into tualocms_page (tualocms_page, path, pug_file, title)
values ('vm-data-check', '/datencheck', 'vm-data-check', 'Online-Datencheck')
on duplicate key update tualocms_page = tualocms_page;
