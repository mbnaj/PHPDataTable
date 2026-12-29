-- The tables of the examples (MySQL / MariaDB)
create table categories (
	id int auto_increment primary key,
	name varchar(100) not null,
	sortkey int not null default 0
) engine=innodb default charset=utf8mb4;

create table articles (
	id int auto_increment primary key,
	category_id int null,
	title varchar(200) not null,
	body text null,
	photo varchar(60) null,
	published tinyint not null default 0,
	created date not null
) engine=innodb default charset=utf8mb4;

insert into categories (name, sortkey) values ('News', 1), ('Guides', 2);
insert into articles (category_id, title, body, published, created) values (1, 'First article', '<p>Hello</p>', 1, '2026-01-01');
