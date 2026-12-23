delimiter ;

create table if not exists vm_nace_codes (
    code varchar(16) not null,
    label varchar(255) not null,
    primary key (code)
);

create table if not exists vm_company_data (
    id varchar(64) not null,
    nace_code varchar(16) not null,
    is_test tinyint not null default 0,

    wahlgruppe integer default 0,
    wahlbezirk integer default 0,

    firma_1 varchar(255) not null default '',
    firma_2 varchar(255) not null default '',
    firma_3 varchar(255) not null default '',
    firma_4 varchar(255) not null default '',
    firma_5 varchar(255) not null default '',
    firma_6 varchar(255) not null default '',

    primary key (id),
    constraint fk_vm_company_nace foreign key (nace_code) references vm_nace_codes (code),
    constraint ck_vm_company_test check (is_test in (0, 1))
) ;
alter table vm_company_data add (
    strasse varchar(255), 
    plz varchar(5),
    ort varchar(255),
    land varchar(255),
    error_count tinyint(4) NOT NULL DEFAULT 0,
    last_error_date datetime DEFAULT NULL,
    status tinyint(4) NOT NULL DEFAULT 0  
);


create table if not exists vm_access_codes (
    pwgen_user	varchar(20),
    pwgen_id	varchar(20),
    pwgen_hash	varchar(80),
    id	varchar(80) not null,
    company_id varchar(64) not null,
    primary key (company_id),
    constraint uq_vm_access_codes_pwgen_user unique (pwgen_user),
    constraint uq_vm_access_codes_pwgen_id unique (pwgen_id),
    constraint fk_vm_access_company foreign key (company_id) references vm_company_data (id)
) ;

alter table vm_access_codes add column if not exists converted tinyint default 0;


create table if not exists vm_company_data_response (
    company_id varchar(64) not null,
    decision enum('confirm', 'change', 'closed', 'admin_confirm') not null,
    original_nace_code varchar(16) not null,
    requested_nace_code varchar(16) null,
    activity_description varchar(2000) null,
    first_name varchar(100) not null,
    last_name varchar(100) not null,
    company_role varchar(150) not null,
    phone varchar(50) null,
    email varchar(254) not null,
    submitted_at timestamp not null default current_timestamp(),
    primary key (company_id),
    constraint fk_vm_response_company foreign key (company_id) references vm_company_data (id),
    constraint fk_vm_response_original_nace foreign key (original_nace_code) references vm_nace_codes (code),
    constraint fk_vm_response_requested_nace foreign key (requested_nace_code) references vm_nace_codes (code),
    constraint ck_vm_response_decision check (
        (decision = 'change' and ((requested_nace_code is null) <> (activity_description is null)))
        or (decision in ('confirm', 'closed') and requested_nace_code is null and activity_description is null)
        or (decision = 'admin_confirm' and requested_nace_code is null and activity_description is null)
    )
) ;
alter table vm_company_data_response add (
    strasse varchar(255), 
    plz varchar(5),
    ort varchar(255),
    land varchar(255) 
);

alter table vm_company_data_response add (
    wahlgruppe integer default 0,
    wahlbezirk integer default 0
);