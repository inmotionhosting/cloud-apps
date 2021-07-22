import mongoose from 'mongoose';
import { toJSON, paginate } from './plugins';

const { Schema } = mongoose;
const appSchema = new Schema(
	{
		name: {
			type: String,
			required: true,
			trim: true,
		},
	},
	{
		timestamps: true,
	}
);

// add plugin that converts mongoose to json
appSchema.plugin( toJSON );
appSchema.plugin( paginate );

/**
 * @typedef AppModel
 */
export const AppModel = mongoose.model( 'App', appSchema );